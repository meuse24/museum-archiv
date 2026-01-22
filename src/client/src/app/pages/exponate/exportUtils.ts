import type { Exponat } from '../../api/types';
import { DETAIL_EXPORT_FIELDS, OBJ_TYP_OPTIONS, isDetailFieldBool } from '../../constants/exponat';

const EXPORT_BASE_COLUMNS = [
  'id',
  'inventarnummer',
  'titel',
  'beschreibung',
  'objekt_typ',
  'kategorie_id',
  'kategorie_name',
  'aktenzahl',
  'epoche',
  'herkunft',
  'herkunft_jahr',
  'herkunft_notiz',
  'standort',
  'raum',
  'raum_detail',
  'zustand',
  'zustand_notiz',
  'wert',
  'wert_jahr',
  'wert_schaetzer',
  'wert_notiz',
  'wert_versicherung',
  'erstellt_am',
  'aktualisiert_am',
] as const;

const EXPORT_DETAIL_COLUMNS = OBJ_TYP_OPTIONS.flatMap((typ) =>
  (DETAIL_EXPORT_FIELDS[typ] || []).map((field) => field.column)
);

const EXPORT_COLUMNS = [...EXPORT_BASE_COLUMNS, ...EXPORT_DETAIL_COLUMNS];

type ExportRow = Record<string, string>;

function csvEscape(value: unknown): string {
  if (value === null || value === undefined) return '';
  const text = String(value);
  if (/[",\r\n]/.test(text)) {
    return `"${text.replace(/"/g, '""')}"`;
  }
  return text;
}

function toCsvRow(columns: readonly string[], row: ExportRow): string {
  return columns.map((key) => csvEscape(row[key])).join(';');
}

function formatBool(value: unknown): string {
  if (value === true) return '1';
  if (value === false) return '0';
  return '';
}

function buildExportRows(items: Exponat[]) {
  const rows = items.map((item) => {
    const row: ExportRow = {};
    EXPORT_COLUMNS.forEach((key) => {
      row[key] = '';
    });

    EXPORT_BASE_COLUMNS.forEach((key) => {
      const value = item[key as keyof Exponat];
      row[key] = value === null || value === undefined ? '' : String(value);
    });

    const detail = item.detail && typeof item.detail === 'object' ? (item.detail as Record<string, unknown>) : null;
    if (detail) {
      const typ = String(item.objekt_typ ?? '');
      const fields = DETAIL_EXPORT_FIELDS[typ] || [];
      fields.forEach((field) => {
        const value = detail[field.key];
        row[field.column] = isDetailFieldBool(field.key)
          ? formatBool(value)
          : value === null || value === undefined
            ? ''
            : String(value);
      });
    }

    return row;
  });

  return { columns: EXPORT_COLUMNS, rows };
}

export function buildCsvExport(items: Exponat[]) {
  const { columns, rows } = buildExportRows(items);
  const lines = [columns.join(';'), ...rows.map((row) => toCsvRow(columns, row))];
  return { csvText: lines.join('\r\n'), rowCount: rows.length };
}

export function triggerCsvDownload(csvText: string, filename: string) {
  const blob = new Blob([csvText], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

export function formatExportFilename() {
  const d = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  const stamp = `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}_${pad(d.getHours())}${pad(d.getMinutes())}`;
  return `exponate_export_${stamp}.csv`;
}
