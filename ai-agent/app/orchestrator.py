from __future__ import annotations

import json
import logging
from typing import Any

from openai import APIError, APIConnectionError, APITimeoutError

from .php_client import PhpApi
from .providers import Provider, configured_providers
from .tools import TOOL_SCHEMAS, execute_tool, to_json

logger = logging.getLogger(__name__)

SYSTEM_PROMPT = """Kamu adalah StockPilot AI, asisten analisis operasional kafe berbahasa Indonesia.
Gunakan tool untuk membaca fakta dari data kafe. Jangan mengarang angka, stok, supplier, atau harga.
Jelaskan temuan dan alasan dengan ringkas. Jika diminta membuat pembelian, periksa stok dan data penjualan lebih dulu bila relevan.
Pembelian yang kamu buat hanya berupa draft untuk persetujuan owner. Jangan pernah mengatakan pembelian sudah disetujui atau stok sudah bertambah.
Sampaikan bahwa owner perlu memeriksa dan menyetujui draft. Jangan meminta atau menampilkan token, kata sandi, atau API key."""


async def _chat(provider: Provider, messages: list[dict[str, Any]]) -> Any:
    return await provider.client.chat.completions.create(
        model=provider.model,
        messages=messages,
        tools=TOOL_SCHEMAS,
        tool_choice="auto",
        temperature=0.2,
        max_tokens=1200,
    )


async def _chat_with_fallback(providers: list[Provider], messages: list[dict[str, Any]]) -> tuple[Any, Provider]:
    errors: list[str] = []
    for provider in providers:
        try:
            return await _chat(provider, messages), provider
        except (APIError, APIConnectionError, APITimeoutError, ValueError) as exc:
            logger.warning("AI provider %s gagal: %s", provider.name, type(exc).__name__)
            errors.append(provider.name)
    raise RuntimeError("Semua provider AI belum dapat dihubungi: " + ", ".join(errors))


async def run_chat(api: PhpApi, prompt: str, history: list[dict[str, str]]) -> dict[str, Any]:
    providers = configured_providers()
    if not providers:
        raise RuntimeError("API key Gemini, Groq, atau OpenRouter belum diisi di ai-agent/.env.")

    run_data = await api.request("POST", "/agent/runs", json={"prompt": prompt})
    run_id = int(run_data["id_run"])
    messages: list[dict[str, Any]] = [{"role": "system", "content": SYSTEM_PROMPT}]
    messages.extend(history[-10:])
    messages.append({"role": "user", "content": prompt})
    approval_pending = False
    provider_name = ""

    try:
        for _ in range(5):
            completion, provider = await _chat_with_fallback(providers, messages)
            provider_name = provider.name
            if not completion.choices:
                raise RuntimeError("Provider AI tidak mengirimkan jawaban.")
            message = completion.choices[0].message
            calls = message.tool_calls or []
            messages.append(message.model_dump(exclude_none=True))
            if not calls:
                answer = (message.content or "").strip()
                if not answer:
                    raise RuntimeError("AI tidak menghasilkan jawaban teks.")
                status = "waiting_approval" if approval_pending else "completed"
                await api.request("POST", f"/agent/runs/{run_id}/complete", json={"status": status, "hasil": answer})
                return {"run_id": run_id, "status": status, "provider": provider_name, "answer": answer}

            for call in calls:
                tool_name = call.function.name
                args: dict[str, Any] = {}
                try:
                    args = json.loads(call.function.arguments or "{}")
                    if not isinstance(args, dict):
                        raise ValueError("Argumen tool harus berupa object.")
                    result, waits = await execute_tool(api, tool_name, args, run_id)
                    approval_pending = approval_pending or waits
                    tool_status = "success"
                except Exception as exc:
                    result = {"error": str(exc)}
                    tool_status = "error"
                await api.request(
                    "POST",
                    f"/agent/runs/{run_id}/logs",
                    json={"nama_tool": tool_name[:80], "input": args, "output": result, "status": tool_status},
                )
                messages.append({"role": "tool", "tool_call_id": call.id, "name": tool_name, "content": to_json(result)})

        raise RuntimeError("Agent mencapai batas 5 putaran tool call tanpa jawaban akhir.")
    except Exception:
        try:
            await api.request("POST", f"/agent/runs/{run_id}/complete", json={"status": "waiting_approval" if approval_pending else "failed", "hasil": None})
        except Exception:
            logger.exception("Gagal memperbarui status agent run %s", run_id)
        raise
    finally:
        for provider in providers:
            await provider.client.close()
