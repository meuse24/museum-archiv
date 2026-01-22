import { Divider, Skeleton, Stack } from '@mui/material';

export function ExponatDetailSkeleton() {
  return (
    <Stack spacing={3}>
      <Stack spacing={1}>
        <Skeleton variant="text" width="70%" height={40} />
        <Skeleton variant="text" width="40%" />
      </Stack>
      <Divider />
      <Stack spacing={2}>
        <Skeleton variant="text" width={200} height={32} />
        {Array.from({ length: 6 }).map((_, i) => (
          <Stack key={i} direction="row" spacing={2}>
            <Skeleton variant="text" width={120} />
            <Skeleton variant="text" width="50%" />
          </Stack>
        ))}
      </Stack>
      <Divider />
      <Stack spacing={2}>
        <Skeleton variant="text" width={150} height={32} />
        <Stack direction="row" spacing={2}>
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} variant="rectangular" width={200} height={150} />
          ))}
        </Stack>
      </Stack>
    </Stack>
  );
}
