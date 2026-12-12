export const TURNOS = [
  { valor: 'feb_mar', texto: 'Feb - Mar' },
  { valor: 'julio', texto: 'Julio' },
  { valor: 'septiembre', texto: 'Septiembre' },
  { valor: 'nov_dic', texto: 'Nov - Dic' },
]

export const textoTurno = (t) => TURNOS.find((x) => x.valor === t)?.texto ?? t

// 2027-02-15 → 15/02/2027 (sin pasar por Date, para no correrse un día por la zona horaria)
export const fechaAR = (iso) => (iso ? iso.split('-').reverse().join('/') : '')
/** "Cargó Pérez, Ana el 09/12/2026" a partir de cargado_por y fecha_carga (timestamp) */
export const textoCarga = (quien, cuando) =>
  quien ? `Cargó ${quien}${cuando ? ' el ' + fechaAR(String(cuando).slice(0, 10)) : ''}` : ''

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

// 2027-02-15 → 15 de febrero de 2027
export const fechaLarga = (iso) => {
  if (!iso) return 'A confirmar'
  const [a, m, d] = iso.split('-')
  return `${parseInt(d, 10)} de ${MESES[parseInt(m, 10) - 1]} de ${a}`
}

export const TURNO_LARGO = { feb_mar: 'Febrero - Marzo', julio: 'Julio', septiembre: 'Septiembre', nov_dic: 'Noviembre - Diciembre' }

export const NOTA_EN_LETRAS = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez']

const UNIDADES = ['cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez',
  'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte',
  'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve']
const DECENAS = { 3: 'treinta', 4: 'cuarenta', 5: 'cincuenta', 6: 'sesenta', 7: 'setenta', 8: 'ochenta', 9: 'noventa' }
const enPalabras = (n) => (n < 30 ? UNIDADES[n] : DECENAS[Math.floor(n / 10)] + (n % 10 ? ' y ' + UNIDADES[n % 10] : ''))

/** 8 → "ocho", 8.5 → "ocho con cincuenta", 7.35 → "siete con treinta y cinco", 6.05 → "seis con cero cinco" */
export function notaEnLetras(valor) {
  if (valor === '' || valor == null) return ''
  const n = Number(String(valor).replace(',', '.'))
  if (!Number.isFinite(n) || n < 1 || n > 10) return ''
  const entero = Math.floor(n)
  const centesimas = Math.round((n - entero) * 100)
  if (!centesimas) return UNIDADES[entero]
  return `${UNIDADES[entero]} con ${centesimas < 10 ? 'cero ' : ''}${enPalabras(centesimas)}`
}

export const RESULTADO_CURSADA = {
  aprobado: 'Aprobado (regular)', promocion: 'Promoción', desaprobado: 'Desaprobado', ausente: 'Ausente', abandono: 'Abandono',
}


export const ESTADO_INSCRIPCION = {
  pendiente_secretaria: { texto: 'Pendiente', clase: 'pill-pendiente' },
  observado_secretaria: { texto: 'Observado', clase: 'pill-observado' },
  aprobado_secretaria: { texto: 'Aprobado', clase: 'pill-aprobado' },
  rechazado_secretaria: { texto: 'Rechazado', clase: 'pill-rechazado' },
  cargado_plataforma: { texto: 'En plataforma', clase: 'pill-cargado' },
  pendiente_validacion_email: { texto: 'Sin validar correo', clase: 'pill-pendiente' },
  inactivo: { texto: 'Inactivo', clase: 'pill-rechazado' },
}

// Cómo se le explica al alumno el estado de su inscripción
export const ESTADO_PARA_ALUMNO = {
  pendiente_secretaria: { tipo: 'info', texto: '⏳ Tu inscripción está siendo revisada por Secretaría.' },
  observado_secretaria: { tipo: 'warn', texto: '📝 Secretaría hizo observaciones. Corregí tus datos en "Mis datos" y volvé a enviarlos.' },
  rechazado_secretaria: { tipo: 'error', texto: '✕ Tu inscripción fue rechazada. Comunicate con Secretaría.' },
  aprobado_secretaria: { tipo: 'ok', texto: '✓ Secretaría aprobó tu inscripción. Falta que TIC te dé de alta en la plataforma.' },
  cargado_plataforma: { tipo: 'ok', texto: '✓ Estás dado/a de alta en la plataforma institucional.' },
}

export const RESULTADO_FINAL = {
  aprobado: { texto: '✓ Aprobado', clase: 'pill-aprobado' },
  reprobado: { texto: '✕ Reprobado', clase: 'pill-rechazado' },
  ausente: { texto: 'Ausente', clase: 'pill-pendiente' },
}

export const RESULTADO_CURSADA_PILL = {
  aprobado: { texto: '✓ Aprobada', clase: 'pill-aprobado' },
  promocion: { texto: '★ Promoción', clase: 'pill-cargado' },
  desaprobado: { texto: '✕ Desaprobada', clase: 'pill-rechazado' },
  ausente: { texto: 'Ausente', clase: 'pill-pendiente' },
  abandono: { texto: 'Abandono', clase: 'pill-rechazado' },
}
