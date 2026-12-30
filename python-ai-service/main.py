from pydantic import BaseModel, Field, validator
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from contextlib import asynccontextmanager
from transformers import AutoTokenizer, AutoModelForSeq2SeqLM
import torch
import time
import logging

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

app = FastAPI(title="LinguaAI Translation Service", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost:5174", "http://127.0.0.1:5174"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

model = None
tokenizer = None
startup_time = 0.0

LANG_CODES = {
    "en": "eng_Latn",
    "km": "khm_Latn",
    "fr": "fra_Latn",
    "de": "deu_Latn",
    "es": "spa_Latn",
    "zh": "zho_Hant",
    "ja": "jpn_Jpan",
    "ko": "kor_Hang",
}

@asynccontextmanager
async def lifespan(app: FastAPI):
    global model, tokenizer, startup_time
    startup_time = time.time()
    model_name = "facebook/nllb-200-distilled-600M"
    try:
        logger.info(f"Loading NLLB model: {model_name}")
        tokenizer = AutoTokenizer.from_pretrained(model_name)
        model = AutoModelForSeq2SeqLM.from_pretrained(model_name, torch_dtype=torch.float32)
        model = model.to("cpu")
        model.eval()
        import gc
        gc.collect()
        param_count = sum(p.numel() for p in model.parameters()) / 1e6
        logger.info(f"Model loaded: {param_count:.1f}M params")
    except Exception as e:
        logger.error(f"Failed to load model: {e}")
        model = None
        tokenizer = None
    yield

app = FastAPI(title="LinguaAI Translation Service", version="1.0.0", lifespan=lifespan)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost:5174", "http://127.0.0.1:5174"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# --- Routes ---

class TranslationRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=10000, description="Text to translate")
    source_language: str = Field(..., pattern=r'^[a-z]{2,3}_?[A-Za-z]?$', description="Source language code")
    target_language: str = Field(..., pattern=r'^[a-z]{2,3}_?[A-Za-z]?$', description="Target language code")
    mode: str = Field("standard", pattern="^(standard|formal|informal|professional|casual)$", description="Translation mode")

    @validator("text")
    def not_empty(cls, v):
        if not v.strip():
            raise ValueError("Text cannot be empty or whitespace only")
        return v


class DetectionRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000, description="Text to detect language of")

@app.get("/")
async def root():
    return {"message": "LinguaAI Translation Service", "status": "running"}

@app.get("/health")
async def health_check():
    uptime = time.time() - startup_time
    model_loaded = model is not None and tokenizer is not None
    return {"status": "ok" if model_loaded else "degraded", "model_loaded": model_loaded, "uptime_seconds": round(uptime, 2)}

@app.post("/translate")
async def translate(request: TranslationRequest):
    if model is None or tokenizer is None:
        raise HTTPException(status_code=503, detail="Model not loaded")
    try:
        src_code = LANG_CODES.get(request.source_language, request.source_language)
        tokenizer.src_lang = src_code
        inputs = tokenizer(request.text, return_tensors="pt")
        inputs = {k: v.to("cpu") for k, v in inputs.items()}
        generated = model.generate(**inputs, max_new_tokens=500)
        result = tokenizer.decode(generated[0], skip_special_tokens=True).strip()
        return {"success": True, "translation": result, "detected_source_language": request.source_language}
    except Exception as e:
        logger.error(f"Translation error: {e}")
        raise HTTPException(status_code=500, detail=str(e))

if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host="0.0.0.0", port=8000)

class DetectionRequest(BaseModel):
    text: str = Field(..., min_length=1, max_length=5000, description="Text to detect language of")

class DetectionResponse(BaseModel):
    language: str
    confidence: float
    method: str

@app.post("/detect-language", response_model=DetectionResponse)
async def detect_language(request: DetectionRequest):
    if not request.text.strip():
        raise HTTPException(status_code=400, detail="Text cannot be empty")
    text_lower = request.text.lower().strip()
    km_indicators = "កខគឃងចានពាក្យូដបានកាសិន"
    en_words = ["the", "and", "hello", "world", "please", "thank"]
    fr_words = ["bonjour", "merci", "s'il", "vous"]
    de_words = ["der", "die", "das", "und", "ich"]
    km_score = sum(1 for c in text_lower if c in km_indicators)
    en_score = sum(1 for w in en_words if w in text_lower)
    fr_score = sum(1 for w in fr_words if w in text_lower)
    de_score = sum(1 for w in de_words if w in text_lower)
    scores = {"km": km_score, "en": en_score, "fr": fr_score, "de": de_score}
    detected = max(scores, key=scores.get) if max(scores.values()) > 0 else "en"
    confidence = min(0.9, 0.3 + 0.1 * scores[detected] / max(1, len(request.text)))
    return DetectionResponse(language=detected, confidence=round(confidence, 2), method="heuristic")


class ExplainResponse(BaseModel):
    text: str
    word_count: int
    explanations: list

@app.post("/explain-word", response_model=ExplainResponse)
async def explain_word(text: str = Field(..., min_length=1)):
    words = text.split()
    explanations = []
    for word in words[:20]:
        explanations.append({
            "word": word,
            "length": len(word),
            "char_type": "unicode" if any(ord(c) > 127 for c in word) else "ascii",
        })
    return ExplainResponse(text=text, word_count=len(words), explanations=explanations)
