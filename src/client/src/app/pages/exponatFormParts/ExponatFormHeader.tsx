import { Button, Stack, Typography } from '@mui/material';
import type { MouseEvent } from 'react';
import { Link } from 'react-router-dom';

import { MenuCard } from '../../components/MenuCard';

type ExponatFormHeaderProps = {
  backLabel?: string;
  onBack: () => void;
  secondaryLabel: string;
  secondaryTo: string;
  onSecondaryClick?: (event: MouseEvent<HTMLAnchorElement>) => void;
  title: string;
};

export function ExponatFormHeader({
  backLabel = 'Zur\u00fcck',
  onBack,
  onSecondaryClick,
  secondaryLabel,
  secondaryTo,
  title,
}: ExponatFormHeaderProps) {
  return (
    <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1} alignItems={{ xs: 'flex-start', sm: 'center' }} justifyContent="space-between">
      <Typography variant="h5">{title}</Typography>
      <MenuCard sx={{ alignSelf: { xs: 'stretch', sm: 'center' }, width: { xs: '100%', sm: 'auto' } }}>
        <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap', rowGap: 1, justifyContent: { xs: 'center', sm: 'flex-end' } }}>
          <Button variant="outlined" size="small" onClick={onBack}>
            {backLabel}
          </Button>
          <Button component={Link} to={secondaryTo} size="small" variant="text" onClick={onSecondaryClick}>
            {secondaryLabel}
          </Button>
        </Stack>
      </MenuCard>
    </Stack>
  );
}
