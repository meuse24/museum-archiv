import { Box, Skeleton, Stack } from '@mui/material';

type Props = { count?: number };

export function ExponatListSkeleton({ count = 5 }: Props) {
  return (
    <Stack spacing={2}>
      {Array.from({ length: count }).map((_, i) => (
        <Box key={i} sx={{ p: 2, border: '1px solid', borderColor: 'divider', borderRadius: 1 }}>
          <Stack spacing={1.5}>
            <Stack direction="row" spacing={2} alignItems="center">
              <Skeleton variant="rectangular" width={80} height={60} />
              <Stack spacing={0.5} sx={{ flex: 1 }}>
                <Skeleton variant="text" width="40%" height={28} />
                <Skeleton variant="text" width="60%" />
                <Skeleton variant="text" width="30%" />
              </Stack>
            </Stack>
          </Stack>
        </Box>
      ))}
    </Stack>
  );
}
