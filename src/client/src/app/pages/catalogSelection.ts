// Formularwert beim Laden erhalten, MUI nur vorhandene Optionen übergeben.
export function catalogSelection(
  value: string | number,
  items: readonly { id: number }[] | undefined,
  disabled = false,
) {
  // MUI liefert bei numerischen MenuItem-Werten Zahlen, geladene Formulare enthalten Text.
  const selected = String(value);
  const missing = selected !== '' && !items?.some((item) => String(item.id) === selected);
  return {
    value: missing ? '' : selected,
    disabled: disabled || !items,
    error: missing && !!items,
    helperText: missing && items ? 'Auswahl nicht mehr verfügbar. Bitte neu auswählen.' : undefined,
  };
}
