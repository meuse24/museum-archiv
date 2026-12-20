import { QueryClient } from '@tanstack/react-query';
import { expect, it } from 'vitest';

import { invalidateExhibitQueries } from './exhibitCache';

it('aktualisiert alle abhängigen Exponatansichten und lässt die Anmeldung unverändert', async () => {
  const client = new QueryClient();
  const keys = [
    ['exponate', 'seite=1'], ['exponat', 'ansicht', 7], ['exponat', 'formular', 7],
    ['v2-report', 'versicherung', true, 2], ['v2-report', 'unvollstaendig'],
    ['v2-valuations', 7], ['v2-attachments', 7],
  ];
  for (const key of [...keys, ['auth', 'me']]) client.setQueryData(key, {});
  await invalidateExhibitQueries(client);
  for (const key of keys) expect(client.getQueryState(key)?.isInvalidated).toBe(true);
  expect(client.getQueryState(['auth', 'me'])?.isInvalidated).toBe(false);
  client.clear();
});
