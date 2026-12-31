FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    HF_HOME=/models \
    TESSDATA_PREFIX=/usr/share/tesseract-ocr/5/tessdata

# System dependencies: ffmpeg for audio decoding, Tesseract OCR with Khmer +
# popular language packs, espeak-ng as an offline TTS fallback.
RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential \
    ffmpeg \
    tesseract-ocr \
    tesseract-ocr-eng \
    tesseract-ocr-khm \
    tesseract-ocr-tha \
    tesseract-ocr-chi-sim \
    tesseract-ocr-chi-tra \
    tesseract-ocr-vie \
    tesseract-ocr-jpn \
    tesseract-ocr-kor \
    tesseract-ocr-fra \
    tesseract-ocr-spa \
    tesseract-ocr-deu \
    tesseract-ocr-ara \
    tesseract-ocr-rus \
    espeak-ng \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY requirements.txt .

# Install Python dependencies
RUN pip install --no-cache-dir -r requirements.txt

# Copy application code
COPY . .

# Pre-download local neural models into the image so the service is keyless
# and fully functional offline at runtime.
RUN python -c "\
from huggingface_hub import snapshot_download, hf_hub_download; \
from faster_whisper import WhisperModel; \
from pathlib import Path; \
snapshot_download('facebook/nllb-200-distilled-600M'); \
snapshot_download('Qwen/Qwen2.5-0.5B-Instruct'); \
WhisperModel('base', device='cpu', compute_type='int8'); \
d = Path('/models/piper-voices'); d.mkdir(parents=True, exist_ok=True); \
[p := hf_hub_download('rhasspy/piper-voices', f'en/en_US/lessac/medium/{f}'), (d / f).write_bytes(Path(p).read_bytes()) \
 for f in ('en_US-lessac-medium.onnx', 'en_US-lessac-medium.onnx.json')]"

EXPOSE 8000

# Health check
HEALTHCHECK --interval=30s --timeout=10s --start-period=120s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://localhost:8000/health', timeout=5)" || exit 1

# Start server
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8000"]
