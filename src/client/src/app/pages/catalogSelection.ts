// Formularwert beim Laden erhalten, MUI nur vorhandene Optionen übergeben.
export function catalogSelection(
  value: string,
  items: readonly { id: number }[] | undefined,
  disabled = false,
) {
  const missing = value !== '' && !items?.some((item) => String(item.id) === value);
  return {
    value: missing ? '' : value,
    disabled: disabled || !items,
    error: missing && !!items,
    helperText: missing && items ? 'Auswahl nicht mehr verfügbar. Bitte neu auswählen.' : undefined,
  };
}
