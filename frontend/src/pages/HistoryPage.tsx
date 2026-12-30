import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const HistoryPage: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [translations, setTranslations] = useState<Array<{
    id: string;
    source_text: string;
    translated_text: string;
    source_language: string;
    target_language: string;
    mode: string;
    created_at: string;
    is_favorite: boolean;
  }>>([]));
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const load = async () => {
      try {
        const response = await axios.get('/api/v1/translations', {
          headers: { Authorization: 'Bearer dummy-token' }
        });
        setTranslations(response.data.data || []);
      } catch (e) {
        console.error('Load history error:', e);
      } finally {
        setLoading(false);
      }
    };
    load();
  }, []);

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('translation_history')}
        </Typography>

        {loading ? (
          <LinearProgress />
        ) : (
          <Grid container>
            {translations.length === 0 ? (
              <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                {t('no_translations')}
              </Typography>
            ) : (
              translations.map((t) => (
                <Box key={t.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                  <Grid container>
                    <Grid item xs={6}>
                      <Typography variant="body2">
                        {t(`language.${t.source_language}`)} → {t(`language.${t.target_language}`)}
                      </Typography>
                    </Grid>
                    <Grid item xs={6} sx={{ textAlign: 'right' }}>
                      <Typography variant="body2">
                        {t(`mode.${t.mode}`)}
                      </Typography>
                    </Grid>
                  </Grid>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap', marginTop: 4 }}>
                    {t.source_text.substring(0, 100)}{t.source_text.length > 100 ? '...' : ''}
                    →
                    {t.translated_text.substring(0, 100)}{t.translated_text.length > 100 ? '...' : ''}
                  </Typography>
                  <Box sx={{ mt: 2, display: 'flex', justifyContent: 'between' }}>
                    <Button
                      variant="text"
                      size="small"
                      sx={{ flexGrow: 1 }}
                      onClick={() => {/* favorite/unfavorite */}}
                    >
                      {t.favorite}
                    </Button>
                    <Button
                      variant="text"
                      size="small"
                      sx={{ flexGrow: 1, marginLeft: 2 }}
                      onClick={() => {/* view */}}
                    >
                      {t.view}
                    </Button>
                  </Box>
                </Box>
              ))
            )}
          </Grid>
        )}
      </Paper>
    </Container>
  );
};

export default HistoryPage;
