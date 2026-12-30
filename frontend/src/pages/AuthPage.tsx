import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText, TextField, FormControlLabel, FormGroup
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const AuthPage: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [email, setEmail] = useState<string>('');
  const [password, setPassword] = useState<string>('');
  const [login, setLogin] = useState<boolean>(true);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string>('');

  const toggleMode = () => setLogin(!login);

  const handleSubmit = async () => {
    setLoading(true);
    setError('');
    try {
      const response = await axios.post('/api/v1/auth/login', {
        email,
        password,
      });
      // In real app, store token
      navigate('/');
    } catch (e: any) {
      setError(e.response?.data?.message || t('login_failed'));
    } finally {
      setLoading(false);
    }
  };

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 400, mx: 'auto' }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3, textAlign: 'center' }}>
          {login ? t('login') : t('register')}
        </Typography>

        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <TextField
              label={t('email')}
              type="email"
              variant="outlined"
              sx={{ mb: 2 }}
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
          </Grid>
          <Grid item xs={12}>
            <TextField
              label={t('password')}
              variant="outlined"
              sx={{ mb: 2 }}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              type={login ? 'password' : 'text'}
            />
          </Grid>
        </Grid>

        <Grid container sx={{ mb: 3, textAlign: 'center' }}>
          <Button
            variant="contained"
            sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, width: '100%' }}
            onClick={handleSubmit}
            disabled={loading}
          >
            {loading ? (
              <LinearProgress size={24} sx={{ marginLeft: 8 }} />
            ) : (
              <Typography variant="body1">{t(login ? 'login' : 'register')}</Typography>
            )}
          </Button>
        </Grid>

        {error && (
          <Alert severity="error">
            <AlertTitle>{t('error')}</AlertTitle>
            <AlertText>{error}</AlertText>
          </Alert>
        )}

        <Grid container sx={{ mt: 4, textAlign: 'center' }}>
          <Button
            variant="text"
            onClick={toggleMode}
          >
            {login ? t('create_account') : t('have_account')}
          </Button>
        </Grid>
      </Paper>
    </Container>
  );
};

export default AuthPage;
