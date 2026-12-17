-- Jalankan satu kali pada stockpilot_fnb jika cash_sessions dibuat dari
-- SQL awal yang belum memiliki kolom id_cafe.
-- Migrasi ini menyalin id_cafe dari akun untuk sesi yang mungkin sudah ada.
ALTER TABLE cash_sessions
    ADD COLUMN id_cafe INT UNSIGNED NULL AFTER id_session;

UPDATE cash_sessions cs
JOIN users u ON u.id_user = cs.id_user
SET cs.id_cafe = u.id_cafe
WHERE cs.id_cafe IS NULL;

ALTER TABLE cash_sessions
    MODIFY id_cafe INT UNSIGNED NOT NULL,
    MODIFY status ENUM('open', 'pending_close', 'closed') NOT NULL DEFAULT 'open',
    ADD KEY idx_cs_cafe (id_cafe, waktu_buka),
    ADD CONSTRAINT fk_cs_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe);
