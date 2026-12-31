#!/usr/bin/env bash

set -e

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND_DIR="$ROOT_DIR/backend"
FRONTEND_DIR="$ROOT_DIR/frontend/linguaai"
AI_DIR="$ROOT_DIR/python-ai-service"
AI_VENV="$HOME/.local/share/linguaai-venv"

AI_PID=""
BACKEND_PID=""
FRONTEND_PID=""

cleanup() {
    echo ""
    echo "Stopping LinguaAI servers..."
    kill $AI_PID "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
    wait $AI_PID "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
}

trap cleanup EXIT INT TERM

echo "Starting LinguaAI Local AI Engine (keyless) on 127.0.0.1:8010..."
cd "$AI_DIR"
if [ -x "$AI_VENV/bin/python" ]; then
    "$AI_VENV/bin/python" -m uvicorn main:app --host 127.0.0.1 --port 8010 &
else
    python3 -m uvicorn main:app --host 127.0.0.1 --port 8010 &
fi
AI_PID=$!

echo "Starting LinguaAI Backend..."

cd "$BACKEND_DIR"
php artisan serve --host=127.0.0.1 --port=8001 &
BACKEND_PID=$!

echo "Starting LinguaAI Frontend..."

cd "$FRONTEND_DIR"

if [ ! -d node_modules ]; then
    echo "Installing frontend dependencies..."
    npm install
fi

npm run dev -- --host 127.0.0.1 &
FRONTEND_PID=$!

wait
