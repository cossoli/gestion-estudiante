export const TURNOS = [
  { valor: 'feb_mar', texto: 'Feb - Mar' },
  { valor: 'julio', texto: 'Julio' },
  { valor: 'septiembre', texto: 'Septiembre' },
  { valor: 'nov_dic', texto: 'Nov - Dic' },
]

export const textoTurno = (t) => TURNOS.find((x) => x.valor === t)?.texto ?? t

// 2027-02-15 → 15/02/2027 (sin pasar por Date, para no correrse un día por la zona horaria)
export const fechaAR = (iso) => (iso ? iso.split('-').reverse().join('/') : '')
