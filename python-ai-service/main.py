import asyncio
import logging
import os
import re
import time
from contextlib import asynccontextmanager
from typing import Any, Optional

from fastapi import Body, FastAPI, HTTPException, Query
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel, Field, field_validator

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

MODEL_NAME = os.getenv("MODEL_NAME", "facebook/nllb-200-distilled-600M")
MODEL_DEVICE = os.getenv("MODEL_DEVICE", "cpu")
MAX_INPUT_TOKENS = int(os.getenv("MAX_INPUT_TOKENS", "512"))
MAX_NEW_TOKENS = int(os.getenv("MAX_NEW_TOKENS", "512"))

model: Any = None
tokenizer: Any = None
startup_time = time.time()

LANG_CODES = {
    "en": "eng_Latn",
    "km": "khm_Latn",
    "zh": "zho_Hans",
    "zh-cn": "zho_Hans",
    "zh-tw": "zho_Hant",
    "th": "tha_Thai",
    "vi": "vie_Latn",
    "ja": "jpn_Jpan",
    "ko": "kor_Hang",
    "fr": "fra_Latn",
    "es": "spa_Latn",
    "de": "deu_Latn",
    "lo": "lao_Laoo",
    "my": "mya_Mymr",
    "id": "ind_Latn",
    "ms": "zsm_Latn",
    "tl": "tgl_Latn",
    "hi": "hin_Deva",
    "ar": "arb_Arab",
    "ru": "rus_Cyrl",
    "pt": "por_Latn",
    "it": "ita_Latn",
    "tr": "tur_Latn",
    "nl": "nld_Latn",
    "pl": "pol_Latn",
    "uk": "ukr_Cyrl",
    "he": "heb_Hebr",
    "fa": "pes_Arab",
    "ur": "urd_Arab",
    "bn": "ben_Beng",
    "ta": "tam_Taml",
    "te": "tel_Telu",
    "mr": "mar_Deva",
    "gu": "guj_Gujr",
    "kn": "kan_Knda",
    "ml": "mal_Mlym",
    "pa": "pan_Guru",
    "si": "sin_Sinh",
    "ne": "npi_Deva",
    "ka": "kat_Geor",
    "hy": "hye_Armn",
    "az": "azj_Latn",
    "kk": "kaz_Cyrl",
    "uz": "uzn_Latn",
    "mn": "khk_Cyrl",
    "sw": "swh_Latn",
    "am": "amh_Ethi",
    "ha": "hau_Latn",
    "yo": "yor_Latn",
    "ig": "ibo_Latn",
    "zu": "zul_Latn",
    "af": "afr_Latn",
    "sq": "als_Latn",
    "bg": "bul_Cyrl",
    "hr": "hrv_Latn",
    "cs": "ces_Latn",
    "da": "dan_Latn",
    "et": "est_Latn",
    "fi": "fin_Latn",
    "el": "ell_Grek",
    "hu": "hun_Latn",
    "is": "isl_Latn",
    "lv": "lvs_Latn",
    "lt": "lit_Latn",
    "mk": "mkd_Cyrl",
    "no": "nob_Latn",
    "ro": "ron_Latn",
    "sk": "slk_Latn",
    "sl": "slv_Latn",
    "sr": "srp_Cyrl",
    "sv": "swe_Latn",
    "be": "bel_Cyrl",
    "bs": "bos_Latn",
    "ca": "cat_Latn",
    "eu": "eus_Latn",
    "gl": "glg_Latn",
    "cy": "cym_Latn",
    "ga": "gle_Latn",
    "mt": "mlt_Latn",
    "lb": "ltz_Latn",
    "ps": "pbt_Arab",
    "ckb": "ckb_Arab",
}

_NLLB_CODE_RE = re.compile(r"^[a-z]{3}_[A-Z][a-z]{3}$")


def resolve_lang_code(code: str) -> Optional[str]:
    """Resolve a short language code (en, km, zh-CN) or raw NLLB code."""
    raw = code.strip()
    normalized = raw.replace("_", "-").lower()
    if normalized in LANG_CODES:
        return LANG_CODES[normalized]
    if _NLLB_CODE_RE.match(raw):
        return raw
    return None


def _load_model() -> None:
    global model, tokenizer
    if model is not None and tokenizer is not None:
        return
    try:
        import torch
        from transformers import AutoModelForSeq2SeqLM, AutoTokenizer

        logger.info("Loading NLLB model: %s", MODEL_NAME)
        loaded_tokenizer = AutoTokenizer.from_pretrained(MODEL_NAME)
        dtype = torch.float16 if MODEL_DEVICE.startswith("cuda") else torch.float32
        loaded_model = AutoModelForSeq2SeqLM.from_pretrained(MODEL_NAME, torch_dtype=dtype)
        loaded_model = loaded_model.to(MODEL_DEVICE)
        loaded_model.eval()
        tokenizer = loaded_tokenizer
        model = loaded_model
        param_count = sum(p.numel() for p in model.parameters()) / 1e6
        logger.info("Model loaded: %.1fM params on %s", param_count, MODEL_DEVICE)
    except Exception as exc:
        logger.error("Failed to load model: %s", exc)
        model = None
        tokenizer = None


@asynccontextmanager
async def lifespan(app: FastAPI):
    global startup_time
    startup_time = time.time()
    await asyncio.to_thread(_load_model)
    yield


app = FastAPI(
    title="LinguaAI Translation Service",
    version="1.0.0",
    lifespan=lifespan,
)

_cors_origins = os.getenv(
    "CORS_ORIGINS",
    "http://localhost:5173,http://127.0.0.1:5173,"
    "http://localhost:5174,http://127.0.0.1:5174",
)
app.add_middleware(
    CORSMiddleware,
    allow_origins=[origin.strip() for origin in _cors_origins.split(",") if origin.strip()],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


class TranslationRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=10000, description="Text to translate")
    source_language: str = Field(
        ...,
        min_length=2,
        max_length=16,
        pattern=r"^[A-Za-z]{2,3}([_-][A-Za-z]{2,4})?$",
        description="Source language code",
    )
    target_language: str = Field(
        ...,
        min_length=2,
        max_length=16,
        pattern=r"^[A-Za-z]{2,3}([_-][A-Za-z]{2,4})?$",
        description="Target language code",
    )
    mode: str = Field(
        "standard",
        pattern="^(standard|formal|informal|professional|casual)$",
        description="Translation mode",
    )

    @field_validator("text")
    @classmethod
    def text_not_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return value


class DetectionRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000, description="Text to detect language of")

    @field_validator("text")
    @classmethod
    def text_not_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return value


class DetectionResponse(BaseModel):
    language: str
    confidence: float
    method: str


class ExplainRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000, description="Text to explain")

    @field_validator("text")
    @classmethod
    def text_not_blank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return value


class ExplainResponse(BaseModel):
    text: str
    word_count: int
    explanations: list


def _translate_text(text: str, source_code: str, target_code: str) -> str:
    assert tokenizer is not None and model is not None
    tokenizer.src_lang = source_code
    inputs = tokenizer(text, return_tensors="pt", truncation=True, max_length=MAX_INPUT_TOKENS)

    device = getattr(model, "device", MODEL_DEVICE)
    device = str(device) if device is not None else MODEL_DEVICE
    encoded = {
        key: value.to(device) if hasattr(value, "to") else value
        for key, value in inputs.items()
    }

    generation_kwargs: dict[str, Any] = {"max_new_tokens": MAX_NEW_TOKENS}
    forced_bos_token_id = tokenizer.convert_tokens_to_ids(target_code)
    if forced_bos_token_id is not None:
        generation_kwargs["forced_bos_token_id"] = forced_bos_token_id

    generated = model.generate(**encoded, **generation_kwargs)
    return tokenizer.decode(generated[0], skip_special_tokens=True).strip()


@app.get("/")
async def root():
    return {"message": "LinguaAI Translation Service", "status": "running"}


@app.get("/health")
async def health_check():
    uptime = time.time() - startup_time
    model_loaded = model is not None and tokenizer is not None
    return {
        "status": "ok" if model_loaded else "degraded",
        "model_loaded": model_loaded,
        "model": MODEL_NAME,
        "uptime_seconds": round(uptime, 2),
    }


@app.post("/translate")
async def translate(request: TranslationRequest):
    if model is None or tokenizer is None:
        raise HTTPException(status_code=503, detail="Model not loaded")

    source_code = resolve_lang_code(request.source_language)
    target_code = resolve_lang_code(request.target_language)
    if source_code is None:
        raise HTTPException(
            status_code=400, detail=f"Unsupported source language: {request.source_language}"
        )
    if target_code is None:
        raise HTTPException(
            status_code=400, detail=f"Unsupported target language: {request.target_language}"
        )
    if source_code == target_code:
        raise HTTPException(
            status_code=400, detail="Source and target languages must be different"
        )

    try:
        result = await asyncio.to_thread(
            _translate_text, request.text, source_code, target_code
        )
        return {
            "success": True,
            "translation": result,
            "detected_source_language": request.source_language,
            "source_language": request.source_language,
            "target_language": request.target_language,
            "mode": request.mode,
        }
    except HTTPException:
        raise
    except Exception as exc:
        logger.exception("Translation error")
        raise HTTPException(status_code=500, detail=str(exc)) from exc


_LATIN_KEYWORDS = {
    "en": ("the", "and", "hello", "world", "please", "thank", "is", "are", "this"),
    "fr": ("bonjour", "merci", "vous", "le", "la", "les", "est", "avec", "pour"),
    "de": ("der", "die", "das", "und", "ich", "ist", "nicht", "mit", "danke"),
    "es": ("hola", "gracias", "el", "la", "los", "es", "con", "por", "que"),
    "pt": ("olá", "obrigado", "obrigada", "você", "não", "com", "para"),
    "it": ("ciao", "grazie", "sono", "che", "per", "con", "non"),
    "vi": ("xin", "chào", "cảm", "ơn", "bạn", "không", "tôi"),
    "id": ("selamat", "terima", "kasih", "yang", "dan", "saya"),
    "tl": ("kumusta", "salamat", "ang", "mga", "ako", "ikaw"),
}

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


def _detect_language(text: str) -> tuple[str, float]:
    stripped = text.strip()
    scores: dict[str, float] = {}

    script_hits: dict[str, int] = {}
    for language, ranges in _SCRIPT_RANGES:
        hits = sum(
            1
            for char in stripped
            if any(start <= ord(char) <= end for start, end in ranges)
        )
        if hits:
            script_hits[language] = hits

    if script_hits:
        best = max(script_hits, key=script_hits.get)
        total_chars = len(stripped)
        confidence = min(0.99, 0.55 + 0.45 * script_hits[best] / max(1, total_chars))
        return best, round(confidence, 2)

    lowered = stripped.lower()
    words = re.findall(r"[a-zà-ÿ']+", lowered)
    for language, keywords in _LATIN_KEYWORDS.items():
        score = sum(1 for word in words if word in keywords)
        if score:
            scores[language] = score

    if not scores:
        return "en", 0.3

    detected = max(scores, key=scores.get)
    total_words = max(1, len(words))
    confidence = min(0.95, 0.35 + 0.6 * scores[detected] / total_words)
    return detected, round(confidence, 2)


@app.post("/detect-language", response_model=DetectionResponse)
async def detect_language(request: DetectionRequest):
    language, confidence = _detect_language(request.text)
    return DetectionResponse(language=language, confidence=confidence, method="heuristic")


def _explain_text(text: str) -> ExplainResponse:
    words = text.split()
    explanations = []
    for word in words[:20]:
        clean = word.strip(".,!?;:\"'()[]{}")
        has_unicode = any(ord(char) > 127 for char in word)
        explanations.append(
            {
                "word": word,
                "length": len(word),
                "char_type": "unicode" if has_unicode else "ascii",
                "clean": clean,
            }
        )
    return ExplainResponse(
        text=text,
        word_count=len(words),
        explanations=explanations,
    )


@app.post("/explain-word", response_model=ExplainResponse)
async def explain_word(
    payload: Optional[ExplainRequest] = Body(default=None),
    text: Optional[str] = Query(default=None, min_length=1),
):
    if payload is not None:
        value = payload.text
    elif text is not None and text.strip():
        value = text
    else:
        raise HTTPException(
            status_code=422,
            detail="Provide text in the JSON body or as a query parameter.",
        )
    return _explain_text(value)


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host="0.0.0.0", port=int(os.getenv("PORT", "8000")))
