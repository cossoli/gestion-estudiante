// Descarga un CSV (separado por ; para que Excel en español lo abra bien)
export function descargarCsv(nombre, encabezados, filas) {
  const celda = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`
  const texto = [encabezados, ...filas].map((f) => f.map(celda).join(';')).join('\r\n')
  const a = document.createElement('a')
  a.href = URL.createObjectURL(new Blob(['﻿' + texto], { type: 'text/csv;charset=utf-8' }))
  a.download = nombre
  a.click()
  URL.revokeObjectURL(a.href)
}
