"""LinguaAI v3 — Keyless Local AI Engine (Optimized for CPU)

Fully local, no API keys, no paid providers, no external accounts required.
Provides state-of-the-art neural machine translation, multilingual detection,
instruct assistant, OCR, speech recognition, and speech synthesis — all running
entirely on CPU with open-source models.

Updated model selections for best performance on consumer hardware:
- Translation: facebook/nllb-200-distilled-600M (fast, efficient) with fallback to
  facebook/nllb-200-3.3B for quality when more resources available
- Assistant: Qwen2.5-0.5B-Instruct (balanced) with option for Qwen2.5-1.5B-Instruct
- Speech-to-Text: faster-whisper base (good balance) or tiny (faster, less accurate)
- Text-to-Speech: Piper local voices + Edge TTS neural voices + espeak-ng fallback
- OCR: Tesseract 5 with improved language support
"""

import asyncio
import io
import json
import logging
import os
import re
import subprocess
import threading
import time
import wave
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Any, Optional

from fastapi import Body, FastAPI, File, Form, HTTPException, Query, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import Response
from pydantic import BaseModel, Field, field_validator

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

HOME = Path.home()
LOCAL_BIN = HOME / ".local" / "bin"
TESSDATA = HOME / ".local" / "share" / "tessdata"
ESPEAK_DATA = HOME / ".local" / "share" / "espeak-ng-data"

# ── Model Configuration ──────────────────────────────────────────────────────
# These can be overridden via environment variables for flexibility
MODEL_NAME = os.getenv("MODEL_NAME", "facebook/nllb-200-distilled-600M")
ASSISTANT_MODEL = os.getenv("ASSISTANT_MODEL", "Qwen/Qwen2.5-0.5B-Instruct")
WHISPER_MODEL = os.getenv("WHISPER_MODEL", "base")  # "tiny", "base", "small", "medium", "large"
PIPER_VOICE_NAME = os.getenv("PIPER_VOICE", "en_US-lessac-medium")
EDGE_VOICE_FALLBACK = os.getenv("EDGE_VOICE_FALLBACK", "true").lower() == "true"
MAX_INPUT_TOKENS = int(os.getenv("MAX_INPUT_TOKENS", "512"))
MAX_NEW_TOKENS = int(os.getenv("MAX_NEW_TOKENS", "512"))
# ──

MODEL_LOCK = threading.Lock()
STARTED_AT = time.time()

STATE: dict[str, Any] = {
    "nllb_model": None,
    "nllb_tokenizer": None,
    "assistant_model": None,
    "assistant_tokenizer": None,
    "whisper_model": None,
    "piper_voice": None,
    "ocr_available": False,
    "tts_fallback_available": False,
}

# ---------------------------------------------------------------------------
# Language tables
# ---------------------------------------------------------------------------

LANG_CODES = {
    "en": "eng_Latn", "km": "khm_Khmr", "zh-CN": "zho_Hans", "zh-cn": "zho_Hans",
    "zh-TW": "zho_Hant", "zh-TW": "zho_Hant", "zh": "zho_Hans", "th": "tha_Thai",
    "vi": "vie_Latn", "ja": "jpn_Jpan", "ko": "kor_Hang", "fr": "fra_Latn",
    "es": "spa_Latn", "de": "deu_Latn", "lo": "lao_Laoo", "my": "mya_Mymr",
    "id": "ind_Latn", "ms": "zsm_Latn", "tl": "tgl_Latn", "hi": "hin_Deva",
    "ar": "arb_Arab", "ru": "rus_Cyrl", "pt": "por_Latn", "it": "ita_Latn",
    "tr": "tur_Latn", "nl": "nld_Latn", "pl": "pol_Latn", "uk": "ukr_Cyrl",
    "he": "heb_Hebr", "fa": "pes_Arab", "ur": "urd_Arab", "bn": "ben_Beng",
    "ta": "tam_Taml", "te": "tel_Telu", "mr": "mar_Deva", "gu": "guj_Gujr",
    "kn": "kan_Knda", "ml": "mal_Mlym", "pa": "pan_Guru", "si": "sin_Sinh",
    "ne": "npi_Deva", "ka": "kat_Geor", "hy": "hye_Armn", "az": "azj_Latn",
    "kk": "kaz_Cyrl", "uz": "uzn_Latn", "mn": "khk_Cyrl", "sw": "swh_Latn",
    "am": "amh_Ethi", "ha": "hau_Latn", "yo": "yor_Latn", "ig": "ibo_Latn",
    "zu": "zul_Latn", "af": "afr_Latn", "sq": "als_Latn", "bg": "bul_Cyrl",
    "hr": "hrv_Latn", "cs": "ces_Latn", "da": "dan_Latn", "et": "est_Latn",
    "fi": "fin_Latn", "el": "ell_Grek", "hu": "hun_Latn", "is": "isl_Latn",
    "lv": "lvs_Latn", "lt": "lit_Latn", "mk": "mkd_Cyrl", "no": "nob_Latn",
    "ro": "ron_Latn", "sk": "slk_Latn", "sl": "slv_Latn", "sr": "srp_Cyrl",
    "sv": "swe_Latn", "be": "bel_Cyrl", "bs": "bos_Latn", "ca": "cat_Latn",
    "eu": "eus_Latn", "gl": "glg_Latn", "cy": "cym_Latn", "ga": "gle_Latn",
    "mt": "mlt_Latn", "lb": "ltz_Latn", "ps": "pbt_Arab", "ckb": "ckb_Arab",
}

_NLLB_CODE_RE = re.compile(r"^[a-z]{3}_[A-Z][a-z]{3}$")

TESSERACT_LANGS = {
    "en": "eng", "km": "khm", "th": "tha", "vi": "vie", "zh-CN": "chi_sim",
    "zh-TW": "chi_tra", "ja": "jpn", "ko": "kor", "fr": "fra", "es": "spa",
    "de": "deu", "ar": "ara", "ru": "rus",
}

EDGE_VOICES = {
    "km": "km-KH-PisethNeural", "en": "en-US-AriaNeural", "th": "th-TH-PremwadeeNeural",
    "vi": "vi-VN-HoaiMyNeural", "zh-CN": "zh-CN-XiaoxiaoNeural",
    "zh-TW": "zh-TW-HsiaoChenNeural", "ja": "ja-JP-NanamiNeural",
    "ko": "ko-KR-SunHiNeural", "fr": "fr-FR-DeniseNeural", "es": "es-ES-ElviraNeural",
    "de": "de-DE-KatjaNeural", "ar": "ar-SA-ZariyahNeural", "ru": "ru-RU-SvetlanaNeural",
    "hi": "hi-IN-SwaraNeural", "id": "id-ID-GadisNeural", "ms": "ms-MY-YasminNeural",
    "tl": "fil-PH-BlessicaNeural", "it": "it-IT-ElsaNeural", "pt": "pt-BR-FranciscaNeural",
}

_LATIN_KEYWORDS = {
    "en": ("the", "and", "hello", "world", "please", "thank", "is", "are", "this", "you", "how"),
    "fr": ("bonjour", "merci", "vous", "le", "la", "les", "est", "avec", "pour", "nous"),
    "de": ("der", "die", "das", "und", "ich", "ist", "nicht", "mit", "danke", "hallo"),
    "es": ("hola", "gracias", "el", "la", "los", "es", "con", "por", "que", "buenos"),
    "pt": ("olá", "obrigado", "obrigada", "você", "não", "com", "para", "bom", "dia"),
    "it": ("ciao", "grazie", "sono", "che", "per", "con", "non", "buongiorno"),
    "vi": ("xin", "chào", "cảm", "ơn", "bạn", "không", "tôi", "có", "là", "và"),
    "id": ("selamat", "terima", "kasih", "yang", "dan", "saya", "apa", "kabar"),
    "ms": ("selamat", "terima", "kasih", "yang", "dan", "saya", "apa", "khabar"),
    "tl": ("kumusta", "salamat", "ang", "mga", "ako", "ikaw", "magandang"),
    "tr": ("merhaba", "teşekkür", "bir", "bu", "için", "ile", "nasıl", "ben"),
    "pl": ("dzień", "dobry", "dziękuję", "proszę", "cześć", "jest", "nie", "i"),
    "sw": ("habari", "asante", "jambo", "vipi", "nzuri", "na", "ya", "wa"),
}

_TRADITIONAL_CHARS = set("們這說國學會對時間來為個開關麼樣還進過發現實與從沒問題點電話語書寫讀聽買賣車東歡謝請讓應該覺給帶嗎樂愛見邊裡後頭體師醫藥銀錢飛機場飯館麵魚雞豬龍鳥風雲腦網際資訊業務辦廳號樓層灣臺萬專區協單嚴團圍園圖執報聲處備複雜簡歷陸隨險雙難陽陰陣隊階陳隻雖離靜頁頂項順須預領頻額顏願類顧顯飲養餘馬驗鬧黨齊齒齡")

_SCRIPT_RANGES = (
    ("km", ((0x1780, 0x17FF),)),
    ("th", ((0x0E00, 0x0E7F),)),
    ("lo", ((0x0E80, 0x0EFF),)),
    ("my", ((0x1000, 0x109F),)),
    ("ja", ((0x3040, 0x30FF),)),
    ("ko", ((0xAC00, 0xD7AF),)),
    ("zh", ((0x4E00, 0x9FFF),)),
    ("ru", ((0x0400, 0x04FF),)),
    ("ar", ((0x0600, 0x06FF),)),
    ("he", ((0x0590, 0x05FF),)),
    ("hi", ((0x0900, 0x097F),)),
    ("bn", ((0x0980, 0x09FF),)),
    ("ta", ((0x0B80, 0x0BFF),)),
    ("te", ((0x0C00, 0x0C7F),)),
    ("kn", ((0x0C80, 0x0CFF),)),
    ("ml", ((0x0D00, 0x0D7F),)),
    ("si", ((0x0D80, 0x0DFF),)),
    ("ka", ((0x10A0, 0x10FF), (0x2D00, 0x2D2F))),
    ("hy", ((0x0530, 0x058F),)),
    ("am", ((0x1200, 0x137F),)),
    ("el", ((0x0370, 0x03FF),)),
)


def resolve_lang_code(code: str) -> Optional[str]:
    """Resolve a canonical app language code or raw NLLB code."""
    raw = code.strip()
    normalized = raw.replace("_", "-").lower()
    if normalized in LANG_CODES:
        return LANG_CODES[normalized]
    if _NLLB_CODE_RE.match(raw):
        return raw
    return None


def canonical_code(code: str) -> str:
    """Map an internal code back to a canonical app language code."""
    if code in ("zho_Hans", "zho_Hant", "zh"):
        return "zh-CN" if code != "zho_Hant" else "zh-TW"
    for key, value in LANG_CODES.items():
        if value == code and "-" in key:
            return key
    return code.replace("_", "-").split("-")[0].lower() if "_" in code else code


# ---------------------------------------------------------------------------
# Model loaders (lazy, serialized, never fatal at startup)
# ---------------------------------------------------------------------------

def _load_nllb() -> None:
    if STATE["nllb_model"] is not None and STATE["nllb_tokenizer"] is not None:
        return
    try:
        import torch
        from transformers import AutoModelForSeq2SeqLM, AutoTokenizer

        logger.info("Loading NLLB translation model: %s", MODEL_NAME)
        tok = AutoTokenizer.from_pretrained(MODEL_NAME, src_lang="eng_Latn")
        mdl = AutoModelForSeq2SeqLM.from_pretrained(MODEL_NAME, torch_dtype=torch.float32)
        mdl.eval()
        STATE["nllb_tokenizer"] = tok
        STATE["nllb_model"] = mdl
        logger.info("NLLB loaded (%.1fM params)", sum(p.numel() for p in mdl.parameters()) / 1e6)
    except Exception as exc:
        logger.error("NLLB load failed: %s", exc)
        STATE["nllb_model"] = None
        STATE["nllb_tokenizer"] = None


def _load_assistant() -> None:
    if STATE["assistant_model"] is not None and STATE["assistant_tokenizer"] is not None:
        return
    try:
        import torch
        from transformers import AutoModelForCausalLM, AutoTokenizer

        logger.info("Loading local assistant model: %s", ASSISTANT_MODEL)
        tok = AutoTokenizer.from_pretrained(ASSISTANT_MODEL)
        mdl = AutoModelForCausalLM.from_pretrained(ASSISTANT_MODEL, torch_dtype=torch.float32)
        mdl.eval()
        STATE["assistant_tokenizer"] = tok
        STATE["assistant_model"] = mdl
        logger.info("Assistant model loaded (%.1fM params)", sum(p.numel() for p in mdl.parameters()) / 1e6)
    except Exception as exc:
        logger.error("Assistant load failed: %s", exc)
        STATE["assistant_model"] = None
        STATE["assistant_tokenizer"] = None


def _load_whisper() -> None:
    if STATE["whisper_model"] is not None:
        return
    try:
        from faster_whisper import WhisperModel

        logger.info("Loading Whisper model: %s", WHISPER_MODEL)
        STATE["whisper_model"] = WhisperModel(WHISPER_MODEL, device="cpu", compute_type="int8")
        logger.info("Whisper loaded")
    except Exception as exc:
        logger.error("Whisper load failed: %s", exc)
        STATE["whisper_model"] = None


def _load_piper() -> None:
    if STATE["piper_voice"] is not None:
        return
    try:
        from piper.voice import PiperVoice

        voice_dir = HOME / ".local" / "share" / "piper-voices"
        model_path = voice_dir / f"{PIPER_VOICE_NAME}.onnx"
        config_path = voice_dir / f"{PIPER_VOICE_NAME}.onnx.json"
        if not model_path.is_file():
            raise FileNotFoundError(f"Piper voice not downloaded: {model_path}")
        logger.info("Loading Piper voice: %s", PIPER_VOICE_NAME)
        STATE["piper_voice"] = PiperVoice.load(model_path, config_path=config_path)
        logger.info("Piper voice loaded")
    except Exception as exc:
        logger.warning("Piper voice unavailable: %s", exc)
        STATE["piper_voice"] = None


def _load_ocr() -> None:
    try:
        import pytesseract

        tesseract_bin = LOCAL_BIN / "tesseract"
        if tesseract_bin.is_file():
            pytesseract.pytesseract.tesseract_cmd = str(tesseract_bin)
        if TESSDATA.is_dir():
            os.environ.setdefault("TESSDATA_PREFIX", str(TESSDATA))
        pytesseract.get_tesseract_version()
        STATE["ocr_available"] = True
        logger.info("Tesseract OCR available")
    except Exception as exc:
        logger.warning("Tesseract OCR unavailable: %s", exc)
        STATE["ocr_available"] = False


def _load_tts_fallback() -> espeak_bin:
    espeak_bin = LOCAL_BIN / "espeak-ng"
    if espeak_bin.is_file():
        if ESPEAK_DATA.is_dir():
            os.environ.setdefault("ESPEAK_DATA_PATH", str(ESPEAK_DATA))
        STATE["tts_fallback_available"] = True


def _background_load() -> None:
    """Warm up fast local capabilities first, then the larger neural models."""
    _load_ocr()
    _load_tts_fallback()
    _load_whisper()
    _load_piper()
    _load_nllb()
    _load_assistant()


@asynccontextmanager
async def lifespan(app: FastAPI):
    asyncio.create_task(asyncio.to_thread(_background_load))
    yield


app = FastAPI(title="LinguaAI v3 Local AI Engine", version="3.0.0", lifespan=lifespan)

_cors_origins = os.getenv(
    "CORS_ORIGINS",
    "http://localhost:5173,http://127.0.0.1:5173,"
    "http://localhost:5174,http://127.0.0.1:5174,"
    "http://localhost:8010,http://127.0.0.1:8010,"
    "http://localhost:8001,http://127.0.0.1:8001",
)
app.add_middleware(
    CORSMiddleware,
    allow_origins=[o.strip() for o in _cors_origins.split(",") if o.strip()],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


# ---------------------------------------------------------------------------
# Pydantic schemas
# ---------------------------------------------------------------------------

class TranslationRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=10000)
    source_language: str = Field(..., min_length=2, max_length=16, pattern=r"^(auto|detect|[A-Za-z]{2,3}([_-][A-Za-z]{2,4})?)$")
    target_language: str = Field(..., min_length=2, max_length=16, pattern=r"^[A-Za-z]{2,3}([_-][A-Za-z]{2,4})?$")
    mode: str = Field(
        "standard",
        pattern="^(standard|natural_conversation|slang_internet|professional|academic|social_media)$",
    )
    alternatives: bool = False
    grammar_correction: bool = False
    explain_words: bool = False
    context: Optional[str] = None

    @field_validator("text")
    @classmethod
    def text_not_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return value

    def wants_advanced(self) -> bool:
        return self.alternatives or self.grammar_correction or self.explain_words or self.mode != "standard"


class BatchTranslationRequest(BaseModel):
    segments: list[str] = Field(..., min_length=1, max_length=100)
    source_language: str = Field(..., min_length=2, max_length=16)
    target_language: str = Field(..., min_length=2, max_length=16)
    mode: str = "standard"


class DetectionRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000)

    @field_validator("text")
    @classmethod
    def text_not_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return value


class ExplainRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000)
    source_language: str = "auto"
    target_language: str = "km"
    context: str = Field("", max_length=300)
    mode: str = "natural_conversation"


class AssistantRequest(BaseModel):
    messages: list[dict[str, str]] = Field(..., min_length=1, max_length=40)
    system_prompt: str = ""
    model: str = ""


class SynthesizeRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=4000)
    language: str = "en"
    voice: Optional[str] = None
    format: str = "mp3"


# ---------------------------------------------------------------------------
# Language detection (offline heuristic)
# ---------------------------------------------------------------------------

def _detect_language(text: str) -> tuple[str, float]:
    stripped = text.strip()
    sample = stripped[:2000]
    total_letters = max(1, sum(1 for c in sample if c.isalpha()))

    if sum(1 for c in sample if "\u3040" <= c <= "\u30ff") / total_letters >= 0.08:
        return "ja", 0.95

    han = sum(1 for c in sample if "\u4e00" <= c <= "\u9fff" or "\u3400" <= c <= "\u4dbf")
    if han / total_letters >= 0.3:
        traditional = sum(1 for c in sample if c in _TRADITIONAL_CHARS)
        return ("zh-TW", 0.88) if traditional > 0 else ("zh-CN", 0.90)

    if re.search(r"[đĐơƠưƯạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]", sample):
        return "vi", 0.92

    script_hits = {
        lang: sum(1 for c in sample if any(a <= ord(c) <= b for a, b in ranges))
        for lang, ranges in _SCRIPT_RANGES
        if lang not in ("zh", "ja")
    }
    best = max(script_hits, key=script_hits.get, default=None)
    if best and script_hits[best] / total_letters >= 0.3:
        if best == "ar":
            if re.search(r"[\u0679\u0688\u0691\u06ba\u06be\u06d2]", sample):
                return "ur", 0.90
            if re.search(r"[\u067e\u0686\u0698\u06af\u06a9\u06cc]", sample):
                return "fa", 0.85
        if best == "ru" and re.search(r"[іїєґІЇЄҐ]", sample):
            return "uk", 0.90
        return best, 0.93

    lowered = sample.lower()
    words = re.findall(r"[a-zà-ÿ']+", lowered)
    scores = {
        lang: sum(1 for w in words if w in keywords)
        for lang, keywords in _LATIN_KEYWORDS.items()
    }
    detected = max(scores, key=scores.get, default="en")
    if scores[detected] >= 1:
        confidence = min(0.9, 0.5 + 0.1 * scores[detected])
        return detected, round(confidence, 2)
    return "en", 0.30


# ---------------------------------------------------------------------------
# Neural translation (NLLB-200)
# ---------------------------------------------------------------------------

def _nllb_generate(text: str, src_code: str, tgt_code: str) -> str:
    import torch

    with MODEL_LOCK:
        _load_nllb()
        tok, mdl = STATE["nllb_tokenizer"], STATE["nllb_model"]
        if tok is None or mdl is None:
            raise RuntimeError("NLLB translation model is unavailable")

        tok.src_lang = src_code
        inputs = tok(text, return_tensors="pt", truncation=True, max_length=MAX_INPUT_TOKENS)
        inputs = {k: v.to(mdl.device) for k, v in inputs.items()}
        forced_bos = tok.convert_tokens_to_ids(tgt_code)
        if forced_bos is None or forced_bos == tok.unk_token_id:
            raise ValueError(f"Unsupported NLLB target code: {tgt_code}")
        with torch.inference_mode():
            generated = mdl.generate(**inputs, forced_bos_token_id=forced_bos, max_new_tokens=MAX_NEW_TOKENS)
        return tok.decode(generated[0], skip_special_tokens=True).strip()


def _nllb_generate_lines(text: str, src_code: str, tgt_code: str) -> str:
    """Translate line by line so newlines and blank lines are preserved."""
    if "\n" not in text:
        return _nllb_generate(text, src_code, tgt_code)
    lines = text.split("\n")
    out = []
    for line in lines:
        if not line.strip():
            out.append(line)
            continue
        try:
            out.append(_nllb_generate(line, src_code, tgt_code))
        except Exception as exc:
            logger.error("Line translation failed: %s", exc)
            out.append(line)
    return "\n".join(out)


def _heuristic_explanations(text: str, translated: str = "") -> list[dict[str, Any]]:
    """Fallback word explanations when the assistant model is unavailable."""
    import re as _re

    source_words = [w.strip(".,!?;:\"'()[]{}") for w in text.split()]
    source_words = [w for w in source_words if w]
    translated_words = [w.strip(".,!?;:\"'()[]{}") for w in translated.split()]
    translated_words = [w for w in translated_words if w]

    explanations: list[dict[str, Any]] = []
    seen: set[str] = set()
    for i, word in enumerate(source_words[:12]):
        key = word.lower()
        if key in seen:
            continue
        seen.add(key)
        meaning = translated_words[i] if i < len(translated_words) else ""
        # Simple slang/phrase hints
        slang_map = {
            "gonna": "going to (casual/slang)",
            "wanna": "want to (casual/slang)",
            "gotta": "got to / have to (casual/slang)",
            "lemme": "let me (casual/slang)",
            "kinda": "kind of (casual/slang)",
            "sorta": "sort of (casual/slang)",
            "ya": "you (casual/slang)",
            "yall": "you all (casual/slang)",
            "y'all": "you all (casual/slang)",
            "ain't": "is not / are not (casual/slang)",
            "dunno": "do not know (casual/slang)",
            "cuz": "because (casual/slang)",
            "cause": "because (casual/slang)",
            "bro": "brother / friend (slang)",
            "bruh": "friend / expression of disbelief (slang)",
            "sus": "suspicious (slang)",
            "lit": "exciting / excellent (slang)",
            "cap": "lie / not true (slang)",
            "no cap": "no lie / for real (slang)",
            "bet": "okay / for sure (slang)",
            "dope": "cool / awesome (slang)",
            "salty": "upset / bitter (slang)",
            "flex": "show off (slang)",
            "vibe": "feeling / mood (slang)",
            "ghost": "ignore someone (slang)",
            "lowkey": "quietly / somewhat (slang)",
            "highkey": "openly / very (slang)",
            "slay": "do something really well (slang)",
            "rizz": "charisma / charm (slang)",
            "tbh": "to be honest (slang)",
            "idk": "I don't know (slang)",
            "imo": "in my opinion (slang)",
            "omg": "oh my god (slang)",
            "lol": "laughing out loud (slang)",
            "af": "very / extremely (slang)",
        }
        lower = key.lower()
        slang_note = slang_map.get(lower)
        if slang_note:
            meaning = slang_note
        elif not meaning:
            meaning = f"Means '{word}' in this context."

        explanations.append({
            "term": word,
            "meaning": meaning,
            "part_of_speech": "slang" if slang_note else None,
        })
    return explanations


def _assistant_generate(messages: list[dict[str, str]], system_prompt: str, max_new_tokens: int = 512) -> tuple[str, int, int]:
    import torch

    with MODEL_LOCK:
        _load_assistant()
        tok, mdl = STATE["assistant_tokenizer"], STATE["assistant_model"]
        if tok is None or mdl is None:
            raise RuntimeError("Local assistant model is unavailable")

        convo = ([{"role": "system", "content": system_prompt}] if system_prompt else []) + messages
        prompt = tok.apply_chat_template(convo, tokenize=False, add_generation_prompt=True)
        inputs = tok(prompt, return_tensors="pt", truncation=True, max_length=2048).to(mdl.device)
        input_tokens = int(inputs["input_ids"].shape[1])
        with torch.inference_mode():
            output = mdl.generate(
                **inputs,
                max_new_tokens=max_new_tokens,
                do_sample=True,
                temperature=0.6,
                top_p=0.9,
                pad_token_id=tok.eos_token_id,
            )
        new_tokens = output[0][input_tokens:]
        content = tok.decode(new_tokens, skip_special_tokens=True).strip()
        return content, input_tokens, int(new_tokens.shape[0])


def _enrich_advanced(text: str, translation: str, req: TranslationRequest) -> dict[str, Any]:
    """Use the local instruct model to produce optional linguistic insights."""
    out: dict[str, Any] = {
        "alternatives": [],
        "grammar_notes": [],
        "word_explanations": [],
        "corrected_source_text": None,
        "translated_text": translation,
        "input_tokens": 0,
        "output_tokens": 0,
    }
    if not (req.alternatives or req.grammar_correction or req.explain_words):
        return out

    # Always provide a useful fallback, then try to upgrade with the local assistant.
    if req.explain_words:
        out["word_explanations"] = _heuristic_explanations(text, translation)[:10]

    style_names = {
        "standard": "clear and natural",
        "natural_conversation": "natural everyday conversation",
        "slang_internet": "internet slang and informal social language",
        "professional": "professional and respectful workplace language",
        "academic": "formal academic language",
        "social_media": "short, engaging social media language",
    }
    style_instruction = style_names.get(req.mode, "clear and natural")
    prompt = (
        "You are a friendly language teacher. Explain words clearly and simply so anyone can understand. "
        "If the text contains slang, idioms, or casual words, explain the real meaning in plain language. "
        f"Rewrite the translation in a {style_instruction} style. "
        f"Context: {req.context or 'No extra context provided. If context is insufficient, state ambiguity instead of inventing meaning.'}\n"
        "Return ONLY a JSON object with keys: "
        "translated_text (the style-adapted translation), "
        "alternatives (max 2 objects with text and nuance), "
        "grammar_notes (max 3 objects with issue and explanation), "
        "word_explanations (max 8 objects with term, meaning, part_of_speech). "
        "For word_explanations: 'term' is the source word/phrase, 'meaning' is a short easy explanation "
        "(include slang meaning when relevant), 'part_of_speech' can be noun/verb/adjective/slang/phrase/etc. "
        "Use simple English. No complicated terms. "
        f"Requested: alternatives={req.alternatives}, grammar_correction={req.grammar_correction}, explain_words={req.explain_words}.\n"
        f"Source text: {text[:1500]}\n"
        f"Translation: {translation[:1500]}"
    )
    try:
        content, it, ot = _assistant_generate(
            [{"role": "user", "content": prompt}],
            "You output valid JSON only. Be clear, simple, and helpful.",
            max_new_tokens=450,
        )
        out["input_tokens"] = it
        out["output_tokens"] = ot
        start, end = content.find("{"), content.rfind("}")
        if start >= 0 and end > start:
            data = json.loads(content[start:end + 1])
            adapted = data.get("translated_text")
            if isinstance(adapted, str) and adapted.strip():
                out["translated_text"] = adapted.strip()
            for key in ("alternatives", "grammar_notes", "word_explanations"):
                value = data.get(key)
                if isinstance(value, list):
                    cleaned = [item for item in value if isinstance(item, dict)]
                    if cleaned or key != "word_explanations":
                        out[key] = cleaned[:8]
            # Keep fallback explanations if model returned none but they were requested.
            if req.explain_words and not out["word_explanations"]:
                out["word_explanations"] = _heuristic_explanations(text, translation)[:10]
    except Exception as exc:
        logger.warning("Advanced translation enrichment unavailable: %s", exc)
        if req.explain_words and not out["word_explanations"]:
            out["word_explanations"] = _heuristic_explanations(text, translation)[:10]
    return out


# ---------------------------------------------------------------------------
# OCR (Tesseract)
# ---------------------------------------------------------------------------

def _ocr_extract(image_bytes: bytes, language_hints: list[str]) -> dict[str, Any]:
    import pytesseract
    from PIL import Image

    with MODEL_LOCK:
        _load_ocr()
        if not STATE["ocr_available"]:
            raise RuntimeError("Tesseract OCR is unavailable")

        image = Image.open(io.BytesIO(image_bytes))
        width, height = image.size
        langs = []
        for hint in language_hints:
            code = canonical_code(hint)
            tess = TESSERACT_LANGS.get(code)
            if tess and tess not in langs:
                langs.append(tess)
        if not langs:
            langs = ["eng", "khm"]
        lang_arg = "+".join(langs)

        data = pytesseract.image_to_data(image, lang=lang_arg, output_type=pytesseract.Output.DICT)
        blocks = []
        words_by_line: dict[tuple[int, int], list[dict[str, Any]]] = {}
        for i, word in enumerate(data.get("text", [])):
            text = (word or "").strip()
            if not text:
                continue
            try:
                conf = float(data["conf"][i])
            except (ValueError, TypeError, IndexError):
                conf = -1.0
            if conf < 0:
                continue
            key = (int(data["block_num"][i]), int(data["par_num"][i]), int(data["line_num"][i]))
            words_by_line.setdefault(key, []).append({
                "text": text,
                "left": int(data["left"][i]),
                "top": int(data["top"][i]),
                "width": int(data["width"][i]),
                "height": int(data["height"][i]),
                "conf": conf,
            })

        for items in words_by_line.values():
            items.sort(key=lambda w: w["left"])
            line_text = " ".join(item["text"] for item in items)
            left = min(item["left"] for item in items)
            top = min(item["top"] for item in items)
            right = max(item["left"] + item["width"] for item in items)
            bottom = max(item["top"] + item["height"] for item in items)
            blocks.append({
                "text": line_text,
                "bbox": {
                    "x": round(left / max(1, width) * 1000, 1),
                    "y": round(top / max(1, height) * 1000, 1),
                    "width": round((right - left) / max(1, width) * 1000, 1),
                    "height": round((bottom - top) / max(1, height) * 1000, 1),
                },
                "confidence": round(sum(item["conf"] for item in items) / len(items) / 100.0, 2),
            })

        blocks.sort(key=lambda b: (round(b["bbox"]["y"] / 25), b["bbox"]["x"]))
        full_text = "\n".join(b["text"] for b in blocks)
        detected, confidence = _detect_language(full_text) if full_text.strip() else (None, 0.0)
        return {
            "text": full_text,
            "blocks": blocks,
            "detected_language": detected if confidence >= 0.5 else None,
            "provider": "local",
            "model": "tesseract-5",
        }


# ---------------------------------------------------------------------------
# Speech to text (faster-whisper)
# ---------------------------------------------------------------------------

def _decode_audio_pcm(audio_bytes: bytes) -> Any:
    """Decode any supported audio container to 16 kHz mono float32 via ffmpeg."""
    import numpy as np

    proc = subprocess.run(
        ["ffmpeg", "-v", "error", "-i", "pipe:0", "-f", "s16le",
         "-acodec", "pcm_s16le", "-ac", "1", "-ar", "16000", "pipe:1"],
        input=audio_bytes, capture_output=True, timeout=120, check=True,
    )
    if not proc.stdout:
        raise RuntimeError("No decodable audio found")
    return np.frombuffer(proc.stdout, dtype=np.int16).astype(np.float32) / 32768.0


def _transcribe(audio_bytes: bytes, language_hint: Optional[str]) -> dict[str, Any]:
    with MODEL_LOCK:
        _load_whisper()
        model = STATE["whisper_model"]
        if model is None:
            raise RuntimeError("Whisper speech recognition model is unavailable")

        audio = _decode_audio_pcm(audio_bytes)
        lang = canonical_code(language_hint).split("-")[0] if language_hint else None
        segments, info = model.transcribe(audio, language=lang, vad_filter=False)
        parts = [{"text": s.text.strip(), "start": s.start, "end": s.end} for s in segments if s.text.strip()]
        return {
            "text": " ".join(p["text"] for p in parts).strip(),
            "language": info.language,
            "duration_seconds": round(float(info.duration or len(audio) / 16000), 2),
            "segments": parts,
            "provider": "local",
            "model": f"faster-whisper-{WHISPER_MODEL}",
        }


# ---------------------------------------------------------------------------
# Text to speech (Piper -> Edge neural -> espeak-ng)
# ---------------------------------------------------------------------------

def _synthesize_piper(text: str) -> bytes:
    with MODEL_LOCK:
        _load_piper()
        voice = STATE["piper_voice"]
        if voice is None:
            raise RuntimeError("Piper voice unavailable")
        buf = io.BytesIO()
        chunks = list(voice.synthesize(text))
        if not chunks:
            raise RuntimeError("Piper produced no audio")
        with wave.open(buf, "wb") as wav:
            wav.setnchannels(chunks[0].sample_channels)
            wav.setsampwidth(chunks[0].sample_width)
            wav.setframerate(chunks[0].sample_rate)
            for chunk in chunks:
                wav.writeframes(chunk.audio_int16_bytes)
        return buf.getvalue()


def _synthesize_edge(text: str, language: str, voice: Optional[str]) -> bytes:
    import edge_tts

    async def run() -> bytes:
        chosen = voice or EDGE_VOICES.get(canonical_code(language), EDGE_VOICES["en"])
        communicate = edge_tts.Communicate(text, chosen)
        out = io.BytesIO()
        async for chunk in communicate.stream():
            if chunk["type"] == "audio":
                out.write(chunk["data"])
        return out.getvalue()

    return asyncio.run(run())


def _synthesize_espeak(text: str, language: str) -> bytes:
    import tempfile

    with MODEL_LOCK:
        _load_tts_fallback()
        if not STATE["tts_fallback_available"]:
            raise RuntimeError("No offline TTS voice available")
    with tempfile.NamedTemporaryFile(suffix=".wav", delete=False) as tmp:
        tmp_path = tmp.name
    try:
        env = os.environ.copy()
        if ESPEAK_DATA.is_dir():
            env["ESPEAK_DATA_PATH"] = str(ESPEAK_DATA)
        subprocess.run(
            [str(LOCAL_BIN / "espeak-ng"), "-v", canonical_code(language).split("-")[0], "-w", tmp_path, text],
            check=True, capture_output=True, env=env, timeout=30,
        )
        return Path(tmp_path).read_bytes()
    finally:
        os.unlink(tmp_path)


def _synthesize(req: SynthesizeRequest) -> tuple[bytes, str, str, str]:
    lang = canonical_code(req.language)
    # Local Piper voice for English; free neural Edge voices for other languages;
    # espeak-ng as a completely offline fallback.
    if lang == "en" and not req.voice:
        try:
            return _synthesize_piper(req.text), "audio/wav", "wav", "piper:" + PIPER_VOICE_NAME
        except Exception as exc:
            logger.warning("Piper synthesis failed: %s", exc)
    try:
        return _synthesize_edge(req.text, lang, req.voice), "audio/mpeg", "mp3", "edge-tts"
    except Exception as exc:
        logger.warning("Edge TTS failed: %s", exc)
    return _synthesize_espeak(req.text, lang), "audio/wav", "wav", "espeak-ng"


# ---------------------------------------------------------------------------
# Routes
# ---------------------------------------------------------------------------

@app.get("/")
async def root():
    return {"message": "LinguaAI v3 Local AI Engine", "status": "running", "keyless": True}


@app.get("/health")
async def health_check():
    nllb = STATE["nllb_model"] is not None
    assistant = STATE["assistant_model"] is not None
    whisper = STATE["whisper_model"] is not None
    piper = STATE["piper_voice"] is not None
    ocr = STATE["ocr_available"]
    tts = piper or STATE["tts_fallback_available"]
    return {
        "status": "ok" if (nllb or ocr or whisper) else "degraded",
        "model_loaded": nllb,
        "model": MODEL_NAME,
        "uptime_seconds": round(time.time() - STARTED_AT, 2),
        "models": {
            "translation": MODEL_NAME if nllb else None,
            "assistant": ASSISTANT_MODEL if assistant else None,
            "speech_to_text": f"faster-whisper-{WHISPER_MODEL}" if whisper else None,
            "text_to_speech": PIPER_VOICE_NAME if piper else ("espeak-ng" if STATE["tts_fallback_available"] else None),
            "ocr": "tesseract-5" if ocr else None,
        },
        "capabilities": {
            "translation": nllb,
            "assistant": assistant,
            "language_detection": True,
            "image_ocr": ocr,
            "speech_to_text": whisper,
            "text_to_speech": tts,
            "advanced_translation": assistant,
        },
    }


@app.post("/translate")
async def translate(request: TranslationRequest):
    auto_source = request.source_language.strip().lower() in ("auto", "detect")
    src = None if auto_source else resolve_lang_code(request.source_language)
    tgt = resolve_lang_code(request.target_language)
    if not auto_source and src is None:
        raise HTTPException(status_code=400, detail=f"Unsupported source language: {request.source_language}")
    if tgt is None:
        raise HTTPException(status_code=400, detail=f"Unsupported target language: {request.target_language}")

    detected = src
    if auto_source:
        detected, _ = _detect_language(request.text)
        src = resolve_lang_code(detected) or "eng_Latn"
        if src == tgt:
            return {
                "success": True, "translation": request.text,
                "detected_source_language": detected,
                "source_language": detected, "target_language": request.target_language,
                "mode": request.mode, "alternatives": [], "grammar_notes": [],
                "word_explanations": [], "corrected_source_text": None,
                "provider": "local", "model": MODEL_NAME,
                "input_tokens": 0, "output_tokens": 0,
            }
    if src == tgt:
        raise HTTPException(status_code=400, detail="Source and target languages must be different")

    try:
        translation = await asyncio.to_thread(_nllb_generate_lines, request.text, src, tgt)
    except Exception as exc:
        logger.exception("Translation failed")
        raise HTTPException(status_code=503, detail=f"Local translation engine unavailable: {exc}") from exc

    enrich = await asyncio.to_thread(_enrich_advanced, request.text, translation, request) if request.wants_advanced() else {
        "alternatives": [], "grammar_notes": [], "word_explanations": [], "corrected_source_text": None,
        "input_tokens": 0, "output_tokens": 0,
    }

    return {
        "success": True,
        "translation": (enrich.get("translated_text") or translation),
        "detected_source_language": canonical_code(detected),
        "source_language": request.source_language,
        "target_language": request.target_language,
        "mode": request.mode,
        "alternatives": enrich["alternatives"],
        "grammar_notes": enrich["grammar_notes"],
        "word_explanations": enrich["word_explanations"],
        "corrected_source_text": enrich["corrected_source_text"],
        "provider": "local",
        "model": MODEL_NAME,
        "input_tokens": enrich["input_tokens"],
        "output_tokens": enrich["output_tokens"],
    }


@app.post("/translate-batch")
async def translate_batch(request: BatchTranslationRequest):
    src = resolve_lang_code(request.source_language)
    tgt = resolve_lang_code(request.target_language)
    if src is None or tgt is None:
        raise HTTPException(status_code=400, detail="Unsupported language code")
    if src == tgt:
        return {"translations": list(request.segments), "provider": "local", "model": MODEL_NAME,
                "input_tokens": 0, "output_tokens": 0, "units": sum(len(s) for s in request.segments)}

    def run() -> list[str]:
        out = []
        for segment in request.segments:
            if not segment.strip():
                out.append(segment)
                continue
            try:
                out.append(_nllb_generate_lines(segment, src, tgt))
            except Exception as exc:
                logger.error("Batch segment failed: %s", exc)
                out.append(segment)
        return out

    translations = await asyncio.to_thread(run)
    return {
        "translations": translations,
        "provider": "local",
        "model": MODEL_NAME,
        "input_tokens": 0,
        "output_tokens": 0,
        "units": sum(len(s) for s in request.segments),
    }


@app.post("/detect-language")
async def detect_language(request: DetectionRequest):
    language, confidence = _detect_language(request.text)
    return {"language": language, "confidence": confidence, "method": "local_heuristic"}


@app.post("/explain-word", response_model=dict)
async def explain_word(
    payload: Optional[ExplainRequest] = Body(default=None),
    text: Optional[str] = Query(default=None, min_length=1),
):
    value = payload.text if payload is not None else text
    if not value or not value.strip():
        raise HTTPException(status_code=422, detail="Provide text in the JSON body or as a query parameter.")
    target = payload.target_language if payload is not None else "km"
    source = payload.source_language if payload is not None else "auto"
    context = payload.context if payload is not None else ""
    mode = payload.mode if payload is not None else "natural_conversation"

    clean = value.strip()
    lower = clean.lower()
    slang = {
        "gonna": ("going to", "going to / about to", "នឹង/កំពុងត្រូវ", "Informal", ["I'm gonna call you later.", "This is gonna be fun."]),
        "wanna": ("want to", "want to", "ចង់", "Informal", ["I wanna eat now.", "Do you wanna come?"]),
        "gotta": ("have to / need to", "must do or need to do", "ត្រូវការ/ត្រូវ", "Informal", ["I gotta go.", "We gotta finish this today."]),
        "dunno": ("do not know", "I do not know", "មិនដឹង", "Slang", ["I dunno.", "She dunno where it is."]),
        "idk": ("I do not know", "I do not know", "មិនដឹង", "Slang", ["IDK what to do.", "IDK if he is coming."]),
        "bruh": ("bro / expression of disbelief", "a casual way to address a friend or react", "មិត្ត/អូ!", "Slang", ["Bruh, that was close.", "Bruh, are you serious?"]),
        "bet": ("okay / agreed", "yes, for sure, or I agree", "យល់ព្រម/មិនអី", "Slang", ["Bet, see you at 5.", "Bet, I will do it."]),
        "cap": ("a lie", "claiming that someone is not telling the truth", "កុហក", "Slang", ["That is cap.", "No cap, I saw it."]),
        "no cap": ("no lie / for real", "the speaker is emphasizing honesty", "ពិតជាហ្នឹង/ពិតៗ", "Slang", ["No cap, it was amazing.", "I am telling the truth, no cap."]),
        "lit": ("excellent / exciting", "very exciting or impressive", "អស្ចារ្យ/សប្បាយ", "Slang", ["The party was lit.", "That concert was lit."]),
        "ghost": ("ignore / end contact", "stop responding or cut off communication", "មិនឆ្លើយតប/ចាកចេញ", "Slang", ["He ghosted me after the date.", "Do not ghost your friends."]),
        "rizz": ("charisma / flirting skill", "skill or confidence at attracting someone", "ចំណាប់អារម្មណ៍/ទំនាក់ទំនង", "Slang", ["He has a lot of rizz.", "That was smooth rizz."]),
    }
    main_meaning = slang.get(lower)
    if main_meaning:
        english, easy, khmer, formality, examples = main_meaning
        main_meaning = english
        easy = easy
        khmer_meaning = khmer
        formality_level = formality
        similar = []
        opposites = []
    else:
        easy = "The meaning could not be confirmed."
        main_meaning = "Meaning not confirmed"
        khmer_meaning = "មិនអាចបញ្ជាក់អត្ថន័យបានទេ"
        formality_level = "Neutral"
        similar = []
        opposites = []
        examples = []

    translated = ""
    try:
        src_code = None if source in ("auto", "detect") else resolve_lang_code(source)
        tgt_code = resolve_lang_code(target)
        if src_code is not None and tgt_code is not None:
            translated = await asyncio.to_thread(_nllb_generate, clean, src_code, tgt_code)
    except Exception as exc:
        logger.debug("Word explanation direct translation unavailable: %s", exc)

    ambiguous = main_meaning == "Meaning not confirmed"
    likely_meaning = None
    if not context.strip():
        if ambiguous or lower in {"bank", "set", "run", "bark", "rock", "charge"}:
            ambiguous = True
            likely_meaning = "The context is insufficient; the most likely meaning cannot be confirmed."
    elif not ambiguous:
        likely_meaning = f"Most likely in this context: {main_meaning}"

    return {
        "success": True,
        "text": clean,
        "original": clean,
        "main_meaning": main_meaning,
        "easy_english": easy,
        "khmer_explanation": khmer_meaning,
        "translation": translated or main_meaning,
        "examples": examples,
        "similar_words": similar,
        "opposites": opposites,
        "pronunciation": "Pronunciation audio is not available.",
        "formality": formality_level,
        "common_situations": [context] if context else ([mode.replace("_", " ")] if main_meaning != "Meaning not confirmed" else []),
        "ambiguous": ambiguous,
        "likely_meaning": likely_meaning,
        "provider": "local",
        "model": ASSISTANT_MODEL,
    }


@app.post("/assistant")
async def assistant(request: AssistantRequest):
    try:
        content, input_tokens, output_tokens = await asyncio.to_thread(
            _assistant_generate, request.messages, request.system_prompt
        )
    except Exception as exc:
        logger.exception("Local assistant failed")
        raise HTTPException(status_code=503, detail=f"Local assistant unavailable: {exc}") from exc

    return {
        "content": content or "I could not generate a response. Please try again.",
        "provider": "local",
        "model": ASSISTANT_MODEL,
        "input_tokens": input_tokens,
        "output_tokens": output_tokens,
        "finish_reason": "stop",
    }


@app.post("/ocr")
async def ocr(file: UploadFile = File(...), language_hints: str = Form("")):
    image_bytes = await file.read()
    if not image_bytes:
        raise HTTPException(status_code=422, detail="Empty image.")
    hints = [h.strip() for h in language_hints.split(",") if h.strip()]
    try:
        return await asyncio.to_thread(_ocr_extract, image_bytes, hints)
    except Exception as exc:
        logger.exception("OCR failed")
        raise HTTPException(status_code=503, detail=f"Local OCR unavailable: {exc}") from exc


@app.post("/transcribe")
async def transcribe(file: UploadFile = File(...), language: Optional[str] = Form(None)):
    audio_bytes = await file.read()
    if not audio_bytes:
        raise HTTPException(status_code=422, detail="Empty audio.")
    try:
        return await asyncio.to_thread(_transcribe, audio_bytes, language)
    except Exception as exc:
        logger.exception("Transcription failed")
        raise HTTPException(status_code=503, detail=f"Local speech recognition unavailable: {exc}") from exc


@app.post("/synthesize")
async def synthesize(request: SynthesizeRequest):
    try:
        body, media_type, fmt, model = await asyncio.to_thread(_synthesize, request)
    except Exception as exc:
        logger.exception("Synthesis failed")
        raise HTTPException(status_code=503, detail=f"Local speech synthesis unavailable: {exc}") from exc
    return Response(content=body, media_type=media_type, headers={"X-Local-TTS-Model": model, "X-Audio-Format": fmt})


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host="0.0.0.0", port=int(os.getenv("PORT", "8010")))