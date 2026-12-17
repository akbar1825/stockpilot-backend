from __future__ import annotations

import json
from datetime import date
from typing import Any

from .php_client import PhpApi


TOOL_SCHEMAS = [
    {
        "type": "function",
        "function": {
            "name": "get_stock_summary",
            "description": "Membaca daftar bahan dan stok kafe, termasuk penanda stok di bawah batas minimum.",
            "parameters": {"type": "object", "properties": {}, "additionalProperties": False},
        },
    },
    {
        "type": "function",
        "function": {
            "name": "get_sales_summary",
            "description": "Membaca ringkasan penjualan, pembelian yang diterima, dan biaya operasional untuk rentang tanggal.",
            "parameters": {
                "type": "object",
                "properties": {
                    "from": {"type": "string", "description": "Tanggal awal YYYY-MM-DD; opsional."},
                    "to": {"type": "string", "description": "Tanggal akhir YYYY-MM-DD; opsional."},
                },
                "additionalProperties": False,
            },
        },
    },
    {
        "type": "function",
        "function": {
            "name": "draft_purchase",
            "description": "Membuat usulan pembelian yang menunggu persetujuan owner. Tidak menyetujui pembelian dan tidak mengubah stok.",
            "parameters": {
                "type": "object",
                "properties": {
                    "id_supplier": {"type": "integer", "description": "ID supplier yang tersedia di kafe."},
                    "items": {
                        "type": "array",
                        "items": {
                            "type": "object",
                            "properties": {
                                "id_ingredient": {"type": "integer"},
                                "jumlah": {"type": "number", "exclusiveMinimum": 0},
                                "harga_satuan": {"type": "number", "minimum": 0},
                            },
                            "required": ["id_ingredient", "jumlah", "harga_satuan"],
                            "additionalProperties": False,
                        },
                        "minItems": 1,
                        "maxItems": 100,
                    },
                },
                "required": ["id_supplier", "items"],
                "additionalProperties": False,
            },
        },
    },
]


async def execute_tool(api: PhpApi, name: str, args: dict[str, Any], run_id: int) -> tuple[dict[str, Any], bool]:
    """Return (tool result, whether the run must wait for owner approval)."""
    if name == "get_stock_summary":
        result = await api.request("GET", "/agent/tools/stock-summary")
        return {"stock": result}, False

    if name == "get_sales_summary":
        start = args.get("from", date.today().replace(day=1).isoformat())
        end = args.get("to", date.today().isoformat())
        result = await api.request("GET", "/agent/tools/sales-summary", params={"from": start, "to": end})
        return result, False

    if name == "draft_purchase":
        payload = {
            "id_supplier": args["id_supplier"],
            "items": args["items"],
            "id_run": run_id,
            "idempotency_key": f"ai-run-{run_id}",
        }
        result = await api.request("POST", "/purchases/drafts", json=payload)
        return result, result.get("approval_status") == "pending"

    raise ValueError("Tool tidak diizinkan.")


def to_json(value: Any) -> str:
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"), default=str)
