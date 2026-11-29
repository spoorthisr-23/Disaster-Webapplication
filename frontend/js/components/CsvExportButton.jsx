import React from 'react';
import { Download } from 'lucide-react';

function escapeCsvValue(value) {
  const text = value === null || value === undefined ? '' : String(value);
  const safeText = /^[\s]*[=+\-@]/.test(text) ? `'${text}` : text;
  return `"${safeText.replace(/"/g, '""')}"`;
}

export function downloadCsv(rows, columns, filename) {
  const header = columns.map((column) => escapeCsvValue(column.label)).join(',');
  const data = rows.map((row) => columns
    .map((column) => escapeCsvValue(column.value(row)))
    .join(','));
  const csv = `\uFEFF${[header, ...data].join('\r\n')}`;
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function CsvExportButton({ rows, columns, filename, disabled = false }) {
  return (
    <button
      type="button"
      disabled={disabled || rows.length === 0}
      onClick={() => downloadCsv(rows, columns, filename)}
      className="inline-flex items-center gap-2 rounded-lg border border-[#D8DEE8] bg-white px-3 py-2 text-sm font-medium text-[#172033] transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
    >
      <Download className="h-4 w-4" />
      Export CSV
    </button>
  );
}

export default CsvExportButton;
