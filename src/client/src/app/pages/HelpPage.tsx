import { Alert, Box, Link, Paper, Stack, Typography } from '@mui/material';
import { Link as RouterLink } from 'react-router-dom';

import { HelpToc } from './help/HelpToc';
import { helpSections, tocItems } from './help/helpContent';

export function HelpPage() {
  return (
    <Stack spacing={2}>
      <Typography variant="h4" component="h1">Hilfe zum Museum-Archiv</Typography>
      <Typography variant="body2" color="text.secondary">
        Schritt-für-Schritt-Hinweise für Erfassung, Recherche, Beilagen, Berichte und Administration.
      </Typography>
      <Alert severity="info">
        {'Ohne Anmeldung sind neben Login und Hilfe auch Einladung, E-Mail-Best\u00e4tigung und Passwort-Wiederherstellung erreichbar. Die Fachdaten bleiben gesch\u00fctzt.'}
      </Alert>

      <Alert severity="info" variant="outlined">
        Sie möchten verstehen, wie Zuordnung, Detailtyp, Art, Grunddaten und Detaildaten zusammenspielen? Das
        Spezialkapitel{' '}
        <Link component={RouterLink} to="/hilfe/datenorganisation" fontWeight={700}>
          Hintergrundwissen zur Organisation der Daten
        </Link>{' '}
        erklärt das Modell Schritt für Schritt an einer Dienstmütze.
      </Alert>

      <HelpToc items={tocItems} />

      {helpSections.map((section) => (
        <Paper key={section.id} component="section" id={section.id} variant="outlined" sx={{ p: { xs: 2, sm: 2.5 }, scrollMarginTop: 16 }}>
          <Typography variant="h6" component="h2">{section.title}</Typography>
          {section.body}
          <Box sx={{ mt: 2 }}>
            <Link href="#toc" variant="caption" color="text.secondary">Zurück zum Inhaltsverzeichnis</Link>
          </Box>
        </Paper>
      ))}
    </Stack>
  );
}
