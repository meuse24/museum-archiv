import type { ReactNode } from 'react';
import { Divider, Typography } from '@mui/material';

export type HelpTocItem = {
  id: string;
  label: string;
};

export type HelpSection = {
  id: string;
  title: string;
  body: ReactNode;
};

export const tocItems: HelpTocItem[] = [
  { id: 'start', label: '1. Einstieg' },
  { id: 'login', label: '2. Login und Rollen' },
  { id: 'suche', label: '3. Suche und Liste' },
  { id: 'pagination', label: '4. Seiten' },
  { id: 'exponat', label: '5. Exponat anlegen und bearbeiten' },
  { id: 'details', label: '6. Detaildaten je Objekt-Typ' },
  { id: 'medien', label: '7. Fotos und Dateien' },
  { id: 'druck', label: '8. Drucken' },
  { id: 'csv', label: '9. CSV-Export' },
  { id: 'referenzen', label: '10. Referenzdaten' },
  { id: 'benutzer', label: '11. Benutzerverwaltung (Admin)' },
  { id: 'besuch', label: '12. Besucherseite (QR-Code/Vorlesen)' },
  { id: 'legacy', label: '13. Info und Danksagung' },
];

export const helpSections: HelpSection[] = [
  {
    id: 'start',
    title: '1. Einstieg',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Die Anwendung dient zur Verwaltung von Exponaten inklusive Medien und Besucherseite.
        </Typography>
        <ul>
          <li>Navigation über das Hamburger-Menü oben rechts.</li>
          <li>Ohne Login sind im Menü nur Login, Hilfe und Break &amp; Play sichtbar.</li>
          <li>Nach dem Login stehen alle Funktionen zur Verfügung.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'login',
    title: '2. Login und Rollen',
    body: (
      <>
        <ul>
          <li>Der Login erfolgt über den Login-Bildschirm.</li>
          <li>Rollen: Benutzer und Admin.</li>
          <li>Admins sehen zusätzlich die Benutzerverwaltung.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'suche',
    title: '3. Suche und Liste',
    body: (
      <ul>
        <li>Die Suche findet Titel und Inventarnummer.</li>
        <li>Filter: Objekt-Typ, Kategorie, Aktenzahl, Epoche, Zustand.</li>
        <li>Ein Klick auf einen Eintrag öffnet die Detailseite.</li>
        <li>CSV-Export nutzt die aktuellen Filter und lädt alle Treffer.</li>
        <li>Listen-Aktionen finden Sie im Drei-Punkte-Menü.</li>
      </ul>
    ),
  },
  {
    id: 'pagination',
    title: '4. Seiten',
    body: (
      <ul>
        <li>Seitengröße: 10/20/50/100.</li>
        <li>Navigation: Zurück/Weiter unter der Liste.</li>
        <li>Aktuelle Seite und Gesamtseiten werden angezeigt.</li>
      </ul>
    ),
  },
  {
    id: 'exponat',
    title: '5. Exponat anlegen und bearbeiten',
    body: (
      <ol>
        <li>Neues Exponat über <strong>Neu</strong> in der Liste.</li>
        <li>Pflichtfelder: Titel und Objekt-Typ.</li>
        <li>Objekt-Typ-Wechsel: Warnung, Detaildaten werden ersetzt.</li>
        <li>Speichern legt an oder aktualisiert.</li>
      </ol>
    ),
  },
  {
    id: 'details',
    title: '6. Detaildaten je Objekt-Typ',
    body: (
      <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
        Je nach Objekt-Typ erscheinen unterschiedliche Detailfelder (z. B. Uniform, Bewaffnung, Ausrüstung).
      </Typography>
    ),
  },
  {
    id: 'medien',
    title: '7. Fotos und Dateien',
    body: (
      <>
        <ul>
          <li>Medienliste zeigt Titel, Typ, Größe und ob es das Titelbild ist.</li>
          <li>Neues Medium über <strong>Medium hinzufügen</strong>.</li>
          <li>Upload mit optionalen Metadaten (Titel, Beschreibung).</li>
          <li>Titelbild kann gesetzt/entfernt werden (nur 1 pro Exponat).</li>
          <li>Reihenfolge via Drag &amp; Drop am Griff links neben dem Vorschaubild.</li>
          <li>Thumbnail öffnet das Medium im neuen Tab.</li>
          <li>Aktionen pro Medium über das Drei-Punkte-Menü.</li>
          <li>Löschen entfernt Medium und Datei.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Hinweis: Bilder werden serverseitig automatisch optimiert.
        </Typography>
      </>
    ),
  },
  {
    id: 'druck',
    title: '8. Drucken',
    body: (
      <ul>
        <li>
          <strong>Einzel-Exponat:</strong> Aktion <code>Drucken</code> im Drei-Punkte-Menü.
        </li>
        <li>
          <strong>Suchergebnis:</strong> Aktion <code>Druckliste</code> im Drei-Punkte-Menü.
        </li>
      </ul>
    ),
  },
  {
    id: 'csv',
    title: '9. CSV-Export',
    body: (
      <ul>
        <li>Exportiert alle passenden Datensätze (bis zu 10.000) als CSV.</li>
        <li>Verwendet die aktuellen Filter, exportiert aber alle Seiten.</li>
        <li>Alle Objekt-Typ-Details sind als Spalten enthalten (Superset).</li>
        <li>CSV-Export über das Drei-Punkte-Menü in der Liste.</li>
      </ul>
    ),
  },
  {
    id: 'referenzen',
    title: '10. Referenzdaten',
    body: (
      <ul>
        <li>Zugriff über den Admin-Bereich: <code>Referenzdaten öffnen</code>.</li>
        <li>Hier werden Kategorien und Aktenplan gepflegt.</li>
        <li>Eingeloggt können neue Einträge angelegt werden.</li>
      </ul>
    ),
  },
  {
    id: 'benutzer',
    title: '11. Benutzerverwaltung (Admin)',
    body: (
      <ul>
        <li>Admins sehen den Menüpunkt <code>Admin</code>.</li>
        <li>Benutzer anlegen, Rolle setzen, Passwort neu setzen, löschen.</li>
        <li>Backups: SQL-Export und Vollbackup starten den Download in neuem Tab.</li>
        <li>Aktionen je Benutzer und bei Backups über das Drei-Punkte-Menü.</li>
        <li>Passwort-Regeln: mindestens 8 Zeichen, Buchstaben + Zahlen.</li>
        <li>Passwortstärke wird direkt unter dem Feld angezeigt (keine Doppel-Eingabe).</li>
      </ul>
    ),
  },
  {
    id: 'besuch',
    title: '12. Besucherseite (QR-Code/Vorlesen)',
    body: (
      <ul>
        <li>Öffentliche Ansicht per QR-Code oder Direktlink.</li>
        <li>QR-Code zum Teilen und Direktlink kopieren.</li>
        <li>Beschreibung kann vorgelesen werden, inkl. Einstellungen.</li>
      </ul>
    ),
  },
  {
    id: 'legacy',
    title: '13. Info und Danksagung',
    body: (
      <>
        <Divider sx={{ my: 2 }} />
        <Typography variant="subtitle2">Danksagung (Komponenten)</Typography>
        <ul>
          <li>TypeScript</li>
          <li>React</li>
          <li>Vite</li>
          <li>React Router</li>
          <li>TanStack Query</li>
          <li>React Hook Form</li>
          <li>Zod</li>
          <li>MUI (Material UI)</li>
          <li>QRCode (node-qrcode)</li>
          <li>Web Speech API</li>
          <li>Fetch API</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>
          Software-Stack (Kurzüberblick)
        </Typography>
        <ul>
          <li>Frontend: React 19 + TypeScript, MUI, React Router, TanStack Query, React Hook Form.</li>
          <li>Build: Vite (Dev-Server und Production-Build).</li>
          <li>Backend: PHP 8.3+ (REST API, kein Framework).</li>
          <li>Datenbank: MariaDB/MySQL.</li>
          <li>Tests: Vitest + React Testing Library (Frontend).</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>
          Danksagung (Tools)
        </Typography>
        <ul>
          <li>OpenAI Codex</li>
          <li>Claude Code (Anthropic)</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          © 2024-2025 Günther Meusburger
        </Typography>
      </>
    ),
  },
];
