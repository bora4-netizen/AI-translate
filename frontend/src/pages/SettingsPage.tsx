import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText, Select, MenuItem, Slider
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const SettingsPage: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [theme, setTheme] = useState<'light' | 'dark'>('light');
  const [voice, setVoice] = useState<string>('alloy');
  const [autoSpeak, setAutoSpeak] = useState(false);
  const [saveHistory, setSaveHistory] = useState(true);
  const [defaultTargetLang, setDefaultTargetLang] = useState<string>('km');

  useEffect(() => {
    const load = async () => {
      try {
        const response = await axios.get('/api/v1/settings', {
          headers: { Authorization: 'Bearer dummy-token' }
        });
        setTheme(response.data.data.theme || 'light');
        setVoice(response.data.data.default_voice || 'alloy');
        setAutoSpeak(response.data.data.auto_speak ?? false);
        setDefaultTargetLang(response.data.data.preferred_target_language || 'km');
      } catch (e) {
        console.error('Load settings error:', e);
      }
    };
    load();
  }, []);

  const saveSettings = async () => {
    try {
      await axios.put('/api/v1/settings', {
        theme,
        default_voice: voice,
        auto_speak: autoSpeak,
        preferred_target_language: defaultTargetLang,
      }, {
        headers: { Authorization: 'Bearer dummy-token' }
      });
    } catch (e) {
      console.error('Save settings error:', e);
    }
  };

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('settings')}
        </Typography>

        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Typography variant="subtitle1" component="p">{t('theme')}</Typography>
          </Grid>
          <Grid item xs={12}>
            <Select
              onChange={(e) => setTheme(e.target.value as 'light' | 'dark')}
              sx={{ width: 300 }}
            >
              <MenuItem value="light">{t('light')}</MenuItem>
              <MenuItem value="dark">{t('dark')}</MenuItem>
            </Select>
          </Grid>
        </Grid>

        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Typography variant="subtitle1" component="p">{t('default_voice')}</Typography>
          </Grid>
          <Grid item xs={12}>
            <Select
              onChange={(e) => setVoice(e.target.value)}
              sx={{ width: 300 }}
            >
              <MenuItem value="alloy">{t('alloy')}</MenuItem>
              <MenuItem value="nova">{t('nova')}</MenuItem>
              <MenuItem value="shimmer">{t('shimmer')}</MenuItem>
            </Select>
          </Grid>
        </Grid>

        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Typography variant="subtitle1" component="p">{t('auto_speak')}</Typography>
          </Grid>
          <Grid item xs={12}>
            <Button
              variant="outlined"
              onClick={() => setAutoSpeak(!autoSpeak)}
              sx={{ width: '100%' }}
            >
              {autoSpeak ? t('enabled') : t('disabled')}
            </Button>
          </Grid>
        </Grid>

        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Typography variant="subtitle1" component="p">{t('preferred_target_language')}</Typography>
          </Grid>
          <Grid item xs={12}>
            <Select
              onChange={(e) => setDefaultTargetLang(e.target.value)}
              sx={{ width: 300 }}
            >
              <MenuItem value="km">{t('khmer')}</MenuItem>
              <MenuItem value="en">{t('english')}</MenuItem>
              <MenuItem value="fr">{t('french')}</MenuItem>
              <MenuItem value="zh-CN">{t('chinese_simplified')}</MenuItem>
              <MenuItem value="zh-TW">{t('chinese_traditional')}</MenuItem>
            </Select>
          </Grid>
        </Grid>

        <Grid container sx={{ mt: 4, textAlign: 'right' }}>
          <Button
            variant="contained"
            sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, px: 3 }}
            onClick={saveSettings}
          >
            {t('save_changes')}
          </Button>
        </Grid>
      </Paper>
    </Container>
  );
};

export default SettingsPage;
