CREATE TABLE IF NOT EXISTS servicios (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    prefijo TEXT NOT NULL UNIQUE CHECK (length(prefijo) BETWEEN 2 AND 4),
    nombre TEXT NOT NULL,
    descripcion TEXT NOT NULL DEFAULT '',
    activo BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS operadores (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre TEXT NOT NULL,
    usuario TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    rol TEXT NOT NULL DEFAULT 'operador' CHECK (rol IN ('operador', 'admin')),
    ventanilla INTEGER NOT NULL DEFAULT 1 CHECK (ventanilla >= 1),
    activo BOOLEAN NOT NULL DEFAULT true,
    es_demo BOOLEAN NOT NULL DEFAULT false,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS turnos (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    servicio_id BIGINT NOT NULL REFERENCES servicios(id),
    fecha DATE NOT NULL,
    consecutivo INTEGER NOT NULL CHECK (consecutivo > 0),
    folio TEXT NOT NULL,
    estado TEXT NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'llamado', 'en_atencion', 'atendido', 'cancelado')),
    operador_id BIGINT REFERENCES operadores(id),
    ventanilla INTEGER,
    motivo_cancelacion TEXT,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    llamado_en TIMESTAMPTZ,
    atencion_en TIMESTAMPTZ,
    cerrado_en TIMESTAMPTZ,
    UNIQUE (servicio_id, fecha, consecutivo),
    UNIQUE (fecha, folio)
);

CREATE TABLE IF NOT EXISTS atenciones (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    turno_id BIGINT NOT NULL REFERENCES turnos(id),
    operador_id BIGINT NOT NULL REFERENCES operadores(id),
    estado_anterior TEXT NOT NULL CHECK (estado_anterior IN ('pendiente', 'llamado', 'en_atencion', 'atendido', 'cancelado')),
    estado_nuevo TEXT NOT NULL CHECK (estado_nuevo IN ('pendiente', 'llamado', 'en_atencion', 'atendido', 'cancelado')),
    nota TEXT,
    creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_turnos_fecha_estado ON turnos (fecha, estado, id);
CREATE INDEX IF NOT EXISTS idx_turnos_servicio_fecha ON turnos (servicio_id, fecha);
CREATE INDEX IF NOT EXISTS idx_turnos_operador_activo ON turnos (operador_id, fecha) WHERE estado IN ('llamado', 'en_atencion');
CREATE INDEX IF NOT EXISTS idx_atenciones_turno_id ON atenciones (turno_id);
CREATE INDEX IF NOT EXISTS idx_atenciones_operador_id ON atenciones (operador_id);
