#!/bin/sh
set -eu
cd "$(dirname "$0")"
cargo build --locked --release -p battle_engine_ffi --target wasm32-unknown-unknown
cp "${CARGO_TARGET_DIR:-target}/wasm32-unknown-unknown/release/battle_engine_ffi.wasm" ../resources/nc/battle.wasm
