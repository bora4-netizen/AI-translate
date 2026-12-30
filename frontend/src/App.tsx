import * as React from 'react';
import { CssBaseline, ThemeProvider, createTheme, PaletteMode } from '@mui/material';
import { Box, Container, Toolbar, IconButton, AppBar } from '@mui/material';
import { OutlinedInput, InputAdornment, InputLabel, Typography } from '@mui/material';
import { Box as BoxChakra } from '@mui/chakra';
import { useState, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate, useRoutes } from 'react-router-dom';
import { MenuIcon } from '@mui/icons-material';
import { Sidebar } from './components/layout/Sidebar';
import { useTranslation as useAppTranslation } from 'react-i18next';

const themes = {
  light: createTheme({
    palette: { mode: 'light', primary: { main: '#673ab7' }, secondary: { main: '#0083e7' } },
  }),
  dark: createTheme({
    palette: { mode: 'dark', primary: { main: '#a5d6a7' }, secondary: { main: '#1976d2' } },
  }),
};

export const App: React.FC = () => {
  const [themeMode, setThemeMode] = useState<'light' | 'dark'>('light');
  const { t } = useTranslation();
  const location = useLocation();
  const navigate = useNavigate();

  // Initialize i18n language from localStorage or default
  useEffect(() => {
    const savedLang = localStorage.getItem('linguaai-language') || 'en';
    // i18next is initialized elsewhere
  }, []);

  const routes = useRoutes([
    { path: '/', element: <TranslationWorkspace /> },
    { path: '/voice', element: <VoiceWorkspace /> },
    { path: '/image', element: <ImageWorkspace /> },
    { path: '/document', element: <DocumentWorkspace /> },
    { path: '/assistant', element: <AssistantWorkspace /> },
    { path: '/history', element: <HistoryPage /> },
    { path: '/favorites', element: <FavoritesPage /> },
    { path: '/settings', element: <SettingsPage /> },
    { path: '/auth', element: <AuthPage /> },
    { path: '/admin', element: <AdminDashboard /> },
  ]);

  return (
    <ThemeProvider theme={themes[themeMode]}>
      <Box sx={{ display: 'flex', height: '100vh', width: '100%' }}>
        <AppBar
          position="fixed"
          sx={{ flexShrink: 0, background: themeMode === 'light' ? '#fff' : '#1e1e1e', padding: 0, boxShadow: 'none' }}
        >
          <Toolbar>
            <Box sx={{ flexGrow: 1 }}>
              <Typography variant="h6" component="h1" sx={{ fontFamily: "'Kantumruy Pro', 'Noto Sans Khmer', sans-serif" }}>
                LinguaAI
              </Typography>
            </Box>
            <Box sx={{ display: 'flex', alignItems: 'center', mr: 2 }}>
              <IconButton onClick={() => setThemeMode(themeMode === 'light' ? 'dark' : 'light')}>
                {themeMode === 'light' ? 'dark_mode' : 'light_mode'}
              </IconButton>
            </Box>
            <IconButton edge="start" color="inherit" aria-label="open drawer" onClick={() => setDrawerOpen(true)}>
              <MenuIcon />
            </IconButton>
          </Toolbar>
        </AppBar>

        <Box sx={{ flexGrow: 1, p: 3, pt: 6, overflowY: 'auto' }}>
          <Sidebar drawerOpen={false} setDrawerOpen={fn => fn} username="User" />
          {routes}
        </Box>
      </Box>
    </ThemeProvider>
  );
};
