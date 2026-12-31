# LinguaAI v3 - Keyless Local AI Engine

## Overview
LinguaAI v3 is a fully keyless, local AI engine that provides neural machine translation, multilingual detection, instruct assistant, OCR, speech recognition, and speech synthesis — all running entirely on CPU with no API keys required.

## Features
- **Translation**: NLLB-200 distilled model (81 languages)
- **Assistant**: Qwen2.5 instruct model
- **Speech-to-Text**: Faster-Whisper (5 model sizes)
- **Text-to-Speech**: Piper → Edge TTS → espeak-ng fallback
- **OCR**: Tesseract 5 (13 languages)
- **Language Detection**: Heuristic algorithm

## Quick Start

```bash
# Install dependencies
cd python-ai-service
pip install fastapi uvicorn transformers torch faster-whisper piper-tts edge-tts pytesseract numpy

# Start the AI engine
python3 main.py

# Server runs on: http://0.0.0.0:8000
# Or: http://127.0.0.1:8010 (via dev.sh)
```

## Full Project Start

```bash
# Start all three services (Python, Laravel, React)
bash dev.sh
```

## API Endpoints
- `GET /` - Engine status
- `GET /health` - Model health check
- `POST /translate` - Neural machine translation
- `POST /detect-language` - Language detection
- `POST /assistant` - Instruct chat
- `POST /ocr` - Image OCR
- `POST /transcribe` - Speech-to-text
- `POST /synthesize` - Text-to-speech

## Configuration
All models configurable via environment variables:
- `MODEL_NAME` - Translation model (default: facebook/nllb-200-distilled-600M)
- `ASSISTANT_MODEL` - Assistant model (default: Qwen/Qwen2.5-0.5B-Instruct)
- `WHISPER_MODEL` - Whisper size (default: base, choices: tiny|base|small|medium|large)
- `PIPER_VOICE_NAME` - TTS voice (default: en_US-lessac-medium)

## License
Keyless local AI — no API keys, no paid providers, no external accounts required.
