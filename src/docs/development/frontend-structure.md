# Frontend-Struktur

**Stand:** 2025-12-26 (nach Projekt-Reorganisation)

## Ordnerlayout

```
/src/client/src
  /app
    /api          (API-Calls, Zod-Schemas, Types)
    /auth         (Auth-Context, Guards)
    /components   (wiederverwendbare UI-Bausteine)
    /pages        (Route-Seiten)
    routes.tsx    (Routing + Layout)
  /lib            (Shared Utilities, z. B. apiFetch)
  theme.tsx        (MUI-Theme)
  index.css        (globale Styles)
```

## Projekt-Struktur (Gesamtübersicht)

```
/
├── src/client/       # React Frontend (Entwicklung)
├── src/api/          # PHP API (Entwicklung)
├── src/lib/          # PHP Libraries
├── src/config/       # PHP Config Templates
├── dist/             # Build-Output (FTP-Upload)
├── database/         # DB-Schema
├── docs/             # Dokumentation
└── uploads/          # Medien (Entwicklung)
```

## Naming Conventions

- Komponenten: `PascalCase` (z. B. `MediaList.tsx`)
- Pages: `*Page.tsx` (z. B. `ExponatePage.tsx`)
- Hooks: `use*` (z. B. `useExponate`)
- API-Module: Verben `list/get/create/update/delete`
- Zod: `*Schema` (z. B. `ExponatSchema`)

## Layering

- `lib/api.ts`: low-level Fetch + CSRF + optionale Zod-Validierung
- `app/api/*`: Endpunkt-spezifische Wrapper + Schemas
- `app/pages/*`: UI + Query Hooks
