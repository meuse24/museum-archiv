# UI-Library Entscheidung

**Entscheidung:** MUI (Material UI)

**Alternativen:** Mantine

**Begründung:**
- Ausgereifte Komponenten für Tabellen, Dialoge, Form Controls; gute Kombi mit React Hook Form.
- Theming/Styling konsistent; Dark-Mode-Themen einfach anpassbar.
- Breite Community/Docs; langfristig wartbar.
- Icons/Date-Picker (`@mui/lab`) verfügbar.

**Risiken:**
- Bundle-Size etwas größer; Tree-Shaking beachten.
- Design-Flexibilität erfordert Theme-Anpassung, um nicht „MUI-Default“ zu bleiben.

**Nächste Schritte:**
- Theme anlegen (Dark, eigene Farben/Typos), Layout-Komponenten auf MUI umstellen.
- Form Controls + RHF-Integration definieren (Input, Select, DatePicker).
- Tabellen/List-Komponenten (Data Display) für Exponate planen.
