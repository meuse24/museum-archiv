import ArrowBackRoundedIcon from '@mui/icons-material/ArrowBackRounded';
import { Button } from '@mui/material';
import { Link } from 'react-router-dom';

export function AdminBackLink() {
  return (
    <Button component={Link} to="/admin" variant="text" startIcon={<ArrowBackRoundedIcon />} sx={{ alignSelf: 'flex-start' }}>
      Admin-Übersicht
    </Button>
  );
}
