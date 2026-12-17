from __future__ import annotations

import os
from typing import Any

import httpx


class PhpApi:
    def __init__(self, bearer_token: str):
        self.base_url = os.getenv("PHP_API_BASE", "http://localhost:8000/api").rstrip("/") + "/"
        self.client = httpx.AsyncClient(
            base_url=self.base_url,
            headers={"Authorization": f"Bearer {bearer_token}"},
            timeout=15.0,
        )

    async def request(self, method: str, path: str, **kwargs: Any) -> Any:
        response = await self.client.request(method, path.lstrip("/"), **kwargs)
        try:
            payload = response.json()
        except ValueError as exc:
            raise RuntimeError("Backend PHP mengembalikan respons yang tidak valid.") from exc
        if response.is_error or payload.get("success") is not True:
            error = payload.get("error", {})
            raise RuntimeError(error.get("message", f"Backend PHP gagal ({response.status_code})."))
        return payload.get("data")

    async def close(self) -> None:
        await self.client.aclose()
