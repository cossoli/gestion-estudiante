// Textos de los correos que Secretaría manda desde su propio programa de correo (mailto:)
const FIRMA = '\n\nSaludos,\nSecretaría — IFDC Río Colorado'

export function correoInscripcion(nombre, estado, observaciones) {
  const obs = observaciones || '(sin observaciones)'
  if (estado === 'observado_secretaria') {
    return {
      asunto: 'IFDC Río Colorado — Observaciones en tu inscripción',
      cuerpo: `Estimado/a ${nombre}:\n\nTu inscripción fue revisada y presenta las siguientes observaciones:\n\n${obs}\n\nIngresá al sistema con tu DNI, corregí los datos y volvé a enviar.` + FIRMA,
    }
  }
  return {
    asunto: 'IFDC Río Colorado — Estado de tu inscripción',
    cuerpo: `Estimado/a ${nombre}:\n\nTu inscripción no pudo ser aprobada por el siguiente motivo:\n\n${obs}\n\nPara más información, comunicate con Secretaría.` + FIRMA,
  }
}

export function correoNoApto(nombre, materia, observaciones) {
  return {
    asunto: 'IFDC Río Colorado — Observación en tu inscripción a materia',
    cuerpo: `Estimado/a ${nombre}:\n\nTe informamos que tu inscripción a la materia "${materia}" fue revisada por Secretaría y presenta el siguiente inconveniente:\n\n${observaciones || '(sin observaciones)'}\n\nPor favor, comunicate con Secretaría para regularizar tu situación.` + FIRMA,
  }
}

export const enlaceMailto = (para, { asunto, cuerpo }) =>
  `mailto:${encodeURIComponent(para)}?subject=${encodeURIComponent(asunto)}&body=${encodeURIComponent(cuerpo)}`
