from __future__ import annotations

import logging
import os
from pathlib import Path

from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel, Field

from .orchestrator import run_chat
from .php_client import PhpApi

load_dotenv(Path(__file__).resolve().parents[1] / ".env")
logging.basicConfig(level=os.getenv("LOG_LEVEL", "INFO"))

app = FastAPI(title="StockPilot AI Agent", version="1.0.0")
origins = [value.strip() for value in os.getenv("AI_CORS_ORIGINS", "http://localhost:5173,http://localhost:3000").split(",") if value.strip()]
app.add_middleware(CORSMiddleware, allow_origins=origins, allow_credentials=False, allow_methods=["GET", "POST"], allow_headers=["Authorization", "Content-Type"])


class ChatMessage(BaseModel):
    role: str
    content: str = Field(min_length=1, max_length=4000)


class ChatRequest(BaseModel):
    message: str = Field(min_length=1, max_length=4000)
    history: list[ChatMessage] = Field(default_factory=list, max_length=10)


@app.get("/health")
async def health() -> dict[str, str]:
    return {"status": "ok", "service": "stockpilot-ai-agent"}


@app.post("/chat")
async def chat(body: ChatRequest, authorization: str | None = Header(default=None)) -> dict:
    if not authorization or not authorization.lower().startswith("bearer "):
        raise HTTPException(status_code=401, detail="Token login backend diperlukan.")
    history = []
    for item in body.history:
        if item.role not in {"user", "assistant"}:
            raise HTTPException(status_code=422, detail="Role riwayat chat tidak valid.")
        history.append({"role": item.role, "content": item.content})

    token = authorization.split(None, 1)[1].strip()
    api = PhpApi(token)
    try:
        return await run_chat(api, body.message.strip(), history)
    except RuntimeError as exc:
        raise HTTPException(status_code=502, detail=str(exc)) from exc
    except Exception as exc:
        logging.exception("Permintaan AI gagal")
        raise HTTPException(status_code=502, detail="Layanan AI gagal memproses permintaan.") from exc
    finally:
        await api.close()
