-- Tabla de sesiones para autenticación por token (etapa 1, 26/11/2026)
CREATE TABLE IF NOT EXISTS sesiones (
  token   CHAR(64) PRIMARY KEY,
  rol     VARCHAR(20) NOT NULL,
  dni     VARCHAR(20),
  creada  TIMESTAMP NOT NULL DEFAULT NOW(),
  expira  TIMESTAMP NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sesiones_expira ON sesiones(expira);
