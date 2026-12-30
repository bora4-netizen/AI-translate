import * as React from 'react';
import { Box, Drawer, List, ListItem, ListItemButton, ListItemText, MenuIcon, CssBaseline, Avatar, Typography } from '@mui/material';
import { Link } from 'react-router-dom';
import { useState, useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate } from 'react-router-dom';
import { LogoutIcon, SettingsIcon } from '@mui/icons-material';

interface SidebarProps {
  drawerOpen: boolean;
  setDrawerOpen: (open: boolean) => void;
  username: string;
}

export const Sidebar: React.FC<SidebarProps> = ({ drawerOpen, setDrawerOpen, username }) => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const location = useLocation();

  const sections = [
    { name: 'translation', path: '/', icon: 'translate' },
    { name: 'voice', path: '/voice', icon: 'mic' },
    { name: 'image', path: '/image', icon: 'image' },
    { name: 'document', path: '/document', icon: 'picture_as_pdf' },
    { name: 'ai-assistant', path: '/assistant', icon: 'robot' },
    { name: 'history', path: '/history', icon: 'history' },
    { name: 'favorites', path: '/favorites', icon: 'favorite' },
    { name: 'settings', path: '/settings', icon: 'settings' },
  ];

  return (
    <Drawer
      variant="permanent"
      anchor="left"
      open={drawerOpen}
      sx={{ width: 250, height: '100vh', flexShrink: 0, background: '#18181b' }}
    >
      <CssBaseline />
      <Box sx={{ px: 2, py: 4 }}>
        <Avatar>
          <Typography variant="h6" sx={{ fontWeight: 600 }}>
            {username?.split(' ')[0] || 'User'}
          </Typography>
        </Avatar>
        <Typography variant="h5" component="h1" sx={{ fontFamily: "'Kantumruy Pro', 'Noto Sans Khmer', sans-serif", marginBottom: 8 }}>
          LinguaAI
        </Typography>
        <Typography variant="subtitle2" color="text.secondary" sx={{ fontSize: 12, marginBottom: 16 }}>
          {t('platform')}
        </Typography>

        <Box sx={{ mt: 4 }}>
          {sections.map((section) => (
            <ListButton
              key={section.name}
              component={Link}
              to={section.path}
              selected={location.pathname === section.path}
            >
              <ListItem button component="li">
                <ListItemText primary={t(`sidebar.${section.name}`)} />
              </ListItem>
            </ListButton>
          ))}
        </Box>

        <Box sx={{ mt: 24, pt: 4, borderTop: '1px solid #3f3f4f' }}>
          <ListItemButton onClick={() => setDrawerOpen(false)}>
            <ListItem button component="li">
              <ListItemText primary={t('sidebar.logout')} />
            </ListItem>
          </ListItemButton>
        </Box>
      </Box>
    </Drawer>
  );
};
