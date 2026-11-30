export const TURNOS = [
  { valor: 'feb_mar', texto: 'Feb - Mar' },
  { valor: 'julio', texto: 'Julio' },
  { valor: 'septiembre', texto: 'Septiembre' },
  { valor: 'nov_dic', texto: 'Nov - Dic' },
]

export const textoTurno = (t) => TURNOS.find((x) => x.valor === t)?.texto ?? t

// 2027-02-15 → 15/02/2027 (sin pasar por Date, para no correrse un día por la zona horaria)
export const fechaAR = (iso) => (iso ? iso.split('-').reverse().join('/') : '')

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

// 2027-02-15 → 15 de febrero de 2027
export const fechaLarga = (iso) => {
  if (!iso) return 'A confirmar'
  const [a, m, d] = iso.split('-')
  return `${parseInt(d, 10)} de ${MESES[parseInt(m, 10) - 1]} de ${a}`
}

export const TURNO_LARGO = { feb_mar: 'Febrero - Marzo', julio: 'Julio', septiembre: 'Septiembre', nov_dic: 'Noviembre - Diciembre' }

export const NOTA_EN_LETRAS = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez']

export const RESULTADO_CURSADA = {
  aprobado: 'Aprobado (regular)', promocion: 'Promoción', desaprobado: 'Desaprobado', ausente: 'Ausente', abandono: 'Abandono',
}
