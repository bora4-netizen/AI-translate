#!/usr/bin/env bash

set -e

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND_DIR="$ROOT_DIR/backend"
FRONTEND_DIR="$ROOT_DIR/frontend/linguaai"

cleanup() {
    echo ""
    echo "Stopping LinguaAI servers..."
    kill "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
    wait "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
}

trap cleanup EXIT INT TERM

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
