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

const FavoritesPage: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [favorites, setFavorites] = useState<Array<{
    id: string;
    translation_id: string;
    note: string;
    created_at: string;
    source_language: string;
    target_language: string;
    translated_text: string;
  }>>([]));
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const load = async () => {
      try {
        const response = await axios.get('/api/v1/favorites', {
          headers: { Authorization: 'Bearer dummy-token' }
        });
        setFavorites(response.data.data || []);
      } catch (e) {
        console.error('Load favorites error:', e);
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
          {t('favorites')}
        </Typography>

        {loading ? (
          <LinearProgress />
        ) : (
          <Grid container>
            {favorites.length === 0 ? (
              <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                {t('no_favorites')}
              </Typography>
            ) : (
              favorites.map((fav) => (
                <Box key={fav.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                  <Grid container>
                    <Grid item xs={4}>
                      <Typography variant="body2">
                        {fav.source_language} → {fav.target_language}
                      </Typography>
                    </Grid>
                    <Grid item xs={4}>
                      <Typography variant="body2" sx={{ whiteSpace: 'pre-wrap' }}>
                        {fav.translated_text.substring(0, 80)}{fav.translated_text.length > 80 ? '...' : ''}
                      </Typography>
                    </Grid>
                    <Grid item xs={4} sx={{ textAlign: 'right' }}>
                      <Typography variant="body2">
                        {fav.note || ''}
                      </Typography>
                    </Grid>
                  </Grid>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap', marginTop: 4 }}>
                    {fav.translated_text}
                  </Typography>
                </Box>
              ))
            )}
          </Grid>
        )}
      </Paper>
    </Container>
  );
};

export default FavoritesPage;
