import type { QueryClient } from '@tanstack/react-query';

// Listen, Detailansichten und Berichte enthalten gemeinsame Exponatdaten.
export async function invalidateExhibitQueries(client: QueryClient, deleted = false) {
  const prefixes = ['exponate', 'exponat', 'v2-report', 'v2-valuations', 'v2-attachments'];
  await Promise.all(prefixes.map((prefix) => client.invalidateQueries({
    queryKey: [prefix],
    // Beim Löschen ist die Detailseite bis zur Navigation noch aktiv.
    refetchType: deleted && prefix === 'exponat' ? 'none' : 'active',
  })));
}
