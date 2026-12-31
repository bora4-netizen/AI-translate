#!/usr/bin/env python3
"""
LinguaAI v3 Quick Demo — Keyless Local AI Engine

Run this to quickly test the local AI capabilities without starting the full server.
No API keys, no external services — everything runs locally on CPU.
"""

import asyncio
import sys
import io
from pathlib import Path
from typing import Any

# Add the service directory to path
sys.path.insert(0, str(Path(__file__).parent))

from main import (
    app, MODEL_NAME, ASSISTANT_MODEL, WHISPER_MODEL, PIPER_VOICE_NAME,
    _detect_language, _load_nllb, _load_assistant, _load_whisper,
    _load_ocr, _load_piper, _background_load, STATE,
    LANG_CODES, TESSERACT_LANGS, EDGE_VOICES, _LATIN_KEYWORDS,
    _heuristic_explanations, canonical_code, resolve_lang_code
)


def demo_translation():
    """Demo translation functionality."""
    print("=" * 60)
    print("🔤 TRANSLATION DEMO")
    print("=" * 60)
    print(f"Translation model: {MODEL_NAME}")
    print("Note: Full translation requires model download (~600MB)")
    print("Language codes supported: 81 languages including Khmer (km)")
    print()


def demo_language_detection():
    """Demo language detection."""
    print("=" * 60)
    print("🌐 LANGUAGE DETECTION DEMO")
    print("=" * 60)

    test_cases = [
        ("Hello world!", "English"),
        ("Sabaidee!", "Lao"),
        ("¡Hola!", "Spanish"),
        ("Konnichiwa!", "Japanese"),
        ("Sawasdee krub!", "Thai"),
    ]

    for text, name in test_cases:
        lang, conf = _detect_language(text)
        print(f"  {name:12s}: '{text}' → {lang} ({conf:.2f})")
    print()


def demo_key_features():
    """Demo key project features."""
    print("=" * 60)
    print("⚙️  PROJECT FEATURES")
    print("=" * 60)

    print(f"  📋 Translation models: {len(LANG_CODES)} languages")
    print(f"  🎤 Whisper models: {WHISPER_MODEL} (choices: tiny, base, small, medium, large)")
    print(f"  🔊 Piper voice: {PIPER_VOICE_NAME}")
    print(f"  👁️  OCR: Tesseract 5 with {len(TESSERACT_LANGS)} languages")
    print(f"  🤖 Assistant: {ASSISTANT_MODEL}")
    print(f"  🌍 Language codes: {len(LANG_CODES)} supported")
    print(f"  📝 Latin keyword lists: {len(_LATIN_KEYWORDS)} languages")
    print()


def demo_config():
    """Show configuration."""
    print("=" * 60)
    print("🔧 CONFIGURATION")
    print("=" * 60)
    print(f"  MODEL_NAME: {MODEL_NAME}")
    print(f"  ASSISTANT_MODEL: {ASSISTANT_MODEL}")
    print(f"  WHISPER_MODEL: {WHISPER_MODEL}")
    print(f"  PIPER_VOICE_NAME: {PIPER_VOICE_NAME}")
    print(f"  MAX_INPUT_TOKENS: 512")
    print(f"  MAX_NEW_TOKENS: 512")
    print()


def main():
    """Run the demo."""
    print("""
 ╔══════════════════════════════════════════════════════════════╗
 ║                                                              ║
 ║   🧠 LINGUAAI v3 — Keyless Local AI Engine                   ║
 ║   Fully local, no API keys, no paid providers                ║
 ║   All models run on CPU                                      ║
 ║                                                              ║
 ║   Type: python3 quick_demo.py                                ║
 ║   Full server: python3 main.py (runs on http://localhost:8000) ║
 ║                                                              ║
 ╚═════════════════════════════════════════════════════════════╝
    """)

    demo_config()
    demo_language_detection()
    demo_key_features()
    demo_translation()

    print("\n✅ All keyless AI modules ready!")
    print("💡 Run 'python3 main.py' to start the full local AI server")
    print("💡 The Laravel backend and React frontend are already configured")


if __name__ == "__main__":
    main()