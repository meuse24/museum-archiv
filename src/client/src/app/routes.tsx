import { Box, CircularProgress, Container, Divider, IconButton, Menu, MenuItem, Stack, Typography } from '@mui/material';
import { lazy, Suspense, type ReactNode, useState } from 'react';
import { Link, Outlet, Route, Routes, useLocation } from 'react-router-dom';
import MenuIcon from '@mui/icons-material/Menu';

import { useMenu } from './hooks/useMenu';

import { LoginPage } from './pages/LoginPage';
import { useAuth } from './auth/AuthContext';
import { RequireAuth } from './auth/RequireAuth';
import { MenuCard } from './components/MenuCard';
import { RouteErrorBoundary } from './components/RouteErrorBoundary';
import { ChangePasswordDialog } from './components/ChangePasswordDialog';
import { EmailVerificationPage, ForgotPasswordPage, InitialPasswordPage, PasswordResetPage, ResendVerificationPage } from './pages/AuthRecoveryPages';

const AdminPage = lazy(() => import('./pages/AdminPage').then((m) => ({ default: m.AdminPage })));
const UserManagementPage = lazy(() => import('./pages/UserManagementPage').then((m) => ({ default: m.UserManagementPage })));
const BackupPage = lazy(() => import('./pages/BackupPage').then((m) => ({ default: m.BackupPage })));
const MaintenancePage = lazy(() => import('./pages/MaintenancePage').then((m) => ({ default: m.MaintenancePage })));
const OperationsLogPage = lazy(() => import('./pages/OperationsLogPage').then((m) => ({ default: m.OperationsLogPage })));
const CatalogAdminPage = lazy(() => import('./pages/CatalogAdminPage').then((m) => ({ default: m.CatalogAdminPage })));
const V2ExponatWizardPage = lazy(() => import('./pages/V2ExponatWizardPage').then((m) => ({ default: m.V2ExponatWizardPage })));
const V2ExponateListPage = lazy(() => import('./pages/V2ExponateListPage').then((m) => ({ default: m.V2ExponateListPage })));
const V2ExponatDetailPage = lazy(() => import('./pages/V2ExponatDetailPage').then((m) => ({ default: m.V2ExponatDetailPage })));
const V2AttachmentsPage = lazy(() => import('./pages/V2AttachmentsPage').then((m) => ({ default: m.V2AttachmentsPage })));
const V2ValuationsPage = lazy(() => import('./pages/V2ValuationsPage').then((m) => ({ default: m.V2ValuationsPage })));
const V2InsuranceReportPage = lazy(() => import('./pages/V2InsuranceReportPage').then((m) => ({ default: m.V2InsuranceReportPage })));
const V2ChecksPage = lazy(() => import('./pages/V2ChecksPage').then((m) => ({ default: m.V2ChecksPage })));
const ReferenceDataPage = lazy(() => import('./pages/ReferenceDataPage').then((m) => ({ default: m.ReferenceDataPage })));
const HelpPage = lazy(() => import('./pages/HelpPage').then((m) => ({ default: m.HelpPage })));
const DataOrganizationHelpPage = lazy(() => import('./pages/DataOrganizationHelpPage').then((m) => ({ default: m.DataOrganizationHelpPage })));
const PausengamePage = lazy(() => import('./pages/PausengamePage').then((m) => ({ default: m.PausengamePage })));
const ExponatVisitorPage = lazy(() => import('./pages/ExponatVisitorPage').then((m) => ({ default: m.ExponatVisitorPage })));

const PageFallback = () => (
  <Stack direction="row" spacing={1} alignItems="center">
    <CircularProgress size={20} /> <Typography variant="body2">Lade Seite...</Typography>
  </Stack>
);

const LazyPage = ({ children }: { children: ReactNode }) => <Suspense fallback={<PageFallback />}>{children}</Suspense>;

const Header = () => {
  const { user, logout } = useAuth();
  const location = useLocation();
  const logoUrl = `${import.meta.env.BASE_URL}logo.png`;
  const menu = useMenu();
  const [passwordDialogOpen, setPasswordDialogOpen] = useState(false);

  const handleLogout = () => {
    menu.handleClose();
    logout();
  };

  return (
    <Box
      sx={{
        mb: 2,
        p: 2,
        border: '1px solid rgba(255,255,255,0.08)',
        borderRadius: 2,
        bgcolor: 'background.paper',
        boxShadow: 3,
        display: 'grid',
        gridTemplateColumns: 'minmax(0, 1fr) auto',
        alignItems: 'center',
        columnGap: 1.5,
      }}
    >
      <Stack
        component={Link}
        to="/"
        direction="row"
        spacing={1.5}
        alignItems="center"
        sx={{ textDecoration: 'none', color: 'inherit', minWidth: 0, flex: 1 }}
      >
        <Box component="img" src={logoUrl} alt="Museum-Archiv Logo" sx={{ width: 36, height: 36, objectFit: 'contain', flexShrink: 0 }} />
        <div style={{ minWidth: 0 }}>
          <Typography
            variant="h6"
            component="div"
            sx={{ color: '#decd9c', fontSize: { xs: '1rem', sm: '1.125rem', md: '1.25rem' }, lineHeight: 1.2 }}
          >
            Museum-Archiv
          </Typography>
          <Typography variant="body2" sx={{ color: 'text.secondary', fontSize: { xs: '0.7rem', sm: '0.75rem', md: '0.875rem' }, lineHeight: 1.3 }}>
            Digitale Sammlung
          </Typography>
        </div>
      </Stack>
      <MenuCard
        sx={{
          display: 'flex',
          justifyContent: 'flex-end',
          alignItems: 'center',
          flexShrink: 0,
        }}
      >
        <Box sx={{ width: '100%', display: 'flex', justifyContent: 'flex-end' }}>
          <IconButton size="small" onClick={menu.handleOpen} aria-label={'Hauptmen\u00fc'}>
            <MenuIcon fontSize="small" />
          </IconButton>
        </Box>
        <Menu
          anchorEl={menu.anchorEl}
          open={menu.open}
          onClose={menu.handleClose}
          autoFocus
          disableRestoreFocus
        >
          {user ? [
              <MenuItem key="identity" disabled>Angemeldet als {user.username}</MenuItem>,
              <Divider key="identity-divider" />,
              <MenuItem key="home" component={Link} to="/" onClick={menu.handleClose} selected={location.pathname === '/'}>
                Home
              </MenuItem>,
              <MenuItem key="exhibits" component={Link} to="/exponate" onClick={menu.handleClose} selected={location.pathname.startsWith('/exponate')}>
                Exponate
              </MenuItem>,
              <MenuItem key="insurance" component={Link} to="/berichte/versicherung" onClick={menu.handleClose} selected={location.pathname === '/berichte/versicherung'}>
                Versicherungsreport
              </MenuItem>,
              <MenuItem key="checks" component={Link} to="/berichte/pruefungen" onClick={menu.handleClose} selected={location.pathname === '/berichte/pruefungen'}>
                {'Prüflisten'}
              </MenuItem>,
              ...(user.role === 'admin' ? [
                  <MenuItem key="catalogs" component={Link} to="/kataloge" onClick={menu.handleClose} selected={location.pathname === '/kataloge'}>
                    Kataloge
                  </MenuItem>,
                  <MenuItem key="admin" component={Link} to="/admin" onClick={menu.handleClose} selected={location.pathname.startsWith('/admin')}>
                    Administration
                  </MenuItem>,
              ] : []),
              <MenuItem key="help" component={Link} to="/hilfe" onClick={menu.handleClose} selected={location.pathname.startsWith('/hilfe')}>
                Hilfe
              </MenuItem>,
              <MenuItem key="game" component={Link} to="/pausengame" onClick={menu.handleClose} selected={location.pathname === '/pausengame'}>
                Break & Play
              </MenuItem>,
              <Divider key="account-divider" />,
              <MenuItem key="change-password"
                onClick={() => {
                  menu.handleClose();
                  setPasswordDialogOpen(true);
                }}
              >
                {'Passwort \u00e4ndern'}
              </MenuItem>,
              <MenuItem key="logout" onClick={handleLogout}>Logout</MenuItem>,
          ] : [
              <MenuItem key="login" component={Link} to="/login" onClick={menu.handleClose} selected={location.pathname === '/login'}>
                Login
              </MenuItem>,
              <MenuItem key="help" component={Link} to="/hilfe" onClick={menu.handleClose} selected={location.pathname.startsWith('/hilfe')}>
                Hilfe
              </MenuItem>,
              <MenuItem key="game" component={Link} to="/pausengame" onClick={menu.handleClose} selected={location.pathname === '/pausengame'}>
                Break & Play
              </MenuItem>,
          ]}
        </Menu>
      </MenuCard>
      <ChangePasswordDialog open={passwordDialogOpen} onClose={() => setPasswordDialogOpen(false)} />
    </Box>
  );
};

const Layout = () => (
  <Box sx={{ minHeight: '100vh', backgroundColor: '#0c0f18', py: 3 }}>
    <Container maxWidth="lg">
      <Header />
      <Box sx={{ border: '1px solid rgba(255,255,255,0.08)', borderRadius: 2, bgcolor: 'background.paper', p: 3, boxShadow: 4 }}>
        <Outlet />
      </Box>
    </Container>
  </Box>
);

const WideLayout = () => (
  <Box sx={{ minHeight: '100vh', backgroundColor: '#0c0f18', py: 3 }}>
    <Container maxWidth={false} disableGutters>
      <Box sx={{ px: { xs: 1, sm: 2, md: 3 } }}>
        <Header />
      </Box>
      <Outlet />
    </Container>
  </Box>
);

const Home = () => (
  <Stack spacing={2}>
    <Typography variant="h5">Willkommen</Typography>
    <Typography variant="body1">
      {'Hier k\u00f6nnen Sie Exponate suchen, bearbeiten und Medien verwalten. Nutzen Sie die Navigation oben, um direkt zu den Bereichen zu wechseln.'}
    </Typography>
  </Stack>
);

const Exponate = () => <Outlet />;

export function AppRoutes() {
  return (
    <Routes>
      <Route
        path="/exponat"
        element={
          <LazyPage>
            <ExponatVisitorPage />
          </LazyPage>
        }
      />
      <Route element={<Layout />}>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/passwort-setzen" element={<InitialPasswordPage />} />
        <Route path="/passwort-vergessen" element={<ForgotPasswordPage />} />
        <Route path="/passwort-zuruecksetzen" element={<PasswordResetPage />} />
        <Route path="/email-bestaetigen" element={<EmailVerificationPage />} />
        <Route path="/bestaetigung-anfordern" element={<ResendVerificationPage />} />
        <Route
          path="/hilfe"
          element={
            <LazyPage>
              <HelpPage />
            </LazyPage>
          }
        />
        <Route
          path="/hilfe/datenorganisation"
          element={
            <LazyPage>
              <DataOrganizationHelpPage />
            </LazyPage>
          }
        />
      </Route>
      <Route element={<WideLayout />}>
        <Route
          path="/pausengame"
          element={
            <LazyPage>
              <PausengamePage />
            </LazyPage>
          }
        />
      </Route>
      <Route
        element={
          <RequireAuth>
            <Layout />
          </RequireAuth>
        }
      >
        <Route path="/" element={<Home />} />
        <Route path="/exponate" element={<Exponate />}>
          <Route index element={<LazyPage><V2ExponateListPage /></LazyPage>} />
          <Route path="neu" element={<LazyPage><V2ExponatWizardPage /></LazyPage>} />
          <Route path=":id/beilagen" element={<LazyPage><V2AttachmentsPage /></LazyPage>} />
          <Route path=":id/werte" element={<LazyPage><V2ValuationsPage /></LazyPage>} />
          <Route path=":id/bearbeiten" element={<LazyPage><V2ExponatWizardPage /></LazyPage>} />
          <Route
            path=":id"
            element={
              <RouteErrorBoundary fallbackPath="/exponate">
                <LazyPage><V2ExponatDetailPage /></LazyPage>
              </RouteErrorBoundary>
            }
          />
        </Route>
        <Route
          path="/referenzdaten"
          element={
            <LazyPage>
              <ReferenceDataPage />
            </LazyPage>
          }
        />
        <Route
          path="/berichte/versicherung"
          element={
            <RouteErrorBoundary fallbackPath="/">
              <LazyPage>
                <V2InsuranceReportPage />
              </LazyPage>
            </RouteErrorBoundary>
          }
        />
        <Route
          path="/berichte/pruefungen"
          element={
            <RouteErrorBoundary fallbackPath="/">
              <LazyPage>
                <V2ChecksPage />
              </LazyPage>
            </RouteErrorBoundary>
          }
        />
        <Route
          path="/kataloge"
          element={
            <RouteErrorBoundary fallbackPath="/">
              <LazyPage>
                <CatalogAdminPage />
              </LazyPage>
            </RouteErrorBoundary>
          }
        />
        <Route
          path="/admin"
          element={
            <RouteErrorBoundary fallbackPath="/">
              <LazyPage>
                <AdminPage />
              </LazyPage>
            </RouteErrorBoundary>
          }
        />
        <Route path="/admin/benutzer" element={<RouteErrorBoundary fallbackPath="/admin"><LazyPage><UserManagementPage /></LazyPage></RouteErrorBoundary>} />
        <Route path="/admin/datensicherung" element={<RouteErrorBoundary fallbackPath="/admin"><LazyPage><BackupPage /></LazyPage></RouteErrorBoundary>} />
        <Route path="/admin/wartung" element={<RouteErrorBoundary fallbackPath="/admin"><LazyPage><MaintenancePage /></LazyPage></RouteErrorBoundary>} />
        <Route path="/admin/betriebsprotokoll" element={<RouteErrorBoundary fallbackPath="/admin"><LazyPage><OperationsLogPage /></LazyPage></RouteErrorBoundary>} />
        <Route path="*" element={<Divider textAlign="center">Not Found</Divider>} />
      </Route>
    </Routes>
  );
}
