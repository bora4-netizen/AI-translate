import * as React from 'react';
import * as ReactDOM from 'react-dom';
import { QueryClientProvider } from '@tanstack/react-query';
import { CssBaseline, ThemeProvider, createTheme, PaletteMode } from '@mui/material';
import { Box, Container } from '@mui/material';
import router from './router';
import { queryClient } from './queryClient';
import { lightTheme, darkTheme } from './theme';

const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

ReactDOM.createRoot(document.getElementById('root') as HTMLElement).render(
  <React.StrictMode>
    <QueryClientProvider client={queryClient}>
      <ThemeProvider theme={prefersDark ? darkTheme : lightTheme}>
        <CssBaseline />
        <Box sx={{ display: 'flex', height: '100vh', width: '100%' }}>
          <router />
        </Box>
      </ThemeProvider>
    </QueryClientProvider>
  </React.StrictMode>
);
