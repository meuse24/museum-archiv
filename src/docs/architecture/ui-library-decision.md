# UI-Library-Entscheidung

**Entscheidung:** Material UI (MUI), gegen die Alternative Mantine.
Getroffen und umgesetzt am 25.12.2025 mit dem React-Rollout, seither
unverändert in Kraft — der gesamte Client baut auf MUI auf.

**Begründung:**
- Ausgereifte Komponenten für Tabellen, Dialoge, Form Controls; gute Kombi
  mit React Hook Form.
- Theming konsistent und einfach anpassbar.
- Breite Community und Dokumentation, langfristig wartbar.

**In Kauf genommen:**
- Größere Bundle-Size als bei einer leichteren Library; Tree-Shaking ist
  deshalb im Blick zu behalten.
- Eigenes Design erfordert bewusste Theme-Anpassung, sonst bleibt die
  Oberfläche „MUI-Default".
