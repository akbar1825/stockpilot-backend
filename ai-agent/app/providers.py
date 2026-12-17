from __future__ import annotations

import os
from dataclasses import dataclass

from openai import AsyncOpenAI


@dataclass
class Provider:
    name: str
    model: str
    client: AsyncOpenAI


def configured_providers() -> list[Provider]:
    providers: list[Provider] = []
    candidates = [
        ("gemini", os.getenv("GEMINI_API_KEY"), os.getenv("GEMINI_MODEL", "gemini-3.5-flash"), "https://generativelanguage.googleapis.com/v1beta/openai/"),
        ("groq", os.getenv("GROQ_API_KEY"), os.getenv("GROQ_MODEL", "openai/gpt-oss-120b"), "https://api.groq.com/openai/v1"),
        ("openrouter", os.getenv("OPENROUTER_API_KEY"), os.getenv("OPENROUTER_MODEL", "openrouter/free"), "https://openrouter.ai/api/v1"),
    ]
    for name, key, model, base_url in candidates:
        if key:
            providers.append(Provider(name, model, AsyncOpenAI(api_key=key, base_url=base_url, timeout=45.0, max_retries=0)))
    return providers
