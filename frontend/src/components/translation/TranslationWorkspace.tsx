import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, InputBase, Button, Avatar, Chip,
  Alert, AlertTitle, AlertText, LinearProgress, Card, CardContent, CardHeader
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { useNavigate } from 'react-router-dom';
import { useSelector as useQuery } from '@tanstack/react-query';
import { useDebounce } from 'use-debounce';
import { fetchTranslations, selectTranslations } from '../store/translationSlice';
import { selectUser, selectToken } from '../store/authSlice';
import axios from 'axios';

const TranslationWorkspace: React.FC = () => {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const dispatch = useDispatch<any>();
  const user = useSelector((state: any) => state.user);
  const token = useSelector((state: any) => state.token);

  const [sourceLang, setSourceLang] = useState('auto');
  const [targetLang, setTargetLang] = useState('km');
  const [mode, setMode] = useState<'standard' | 'formal' | 'informal' | 'professional' | 'casual'>('standard');
  const [text, setText] = useState('');
  const [translated, setTranslated] = useState<string>('');
  const [loading, setLoading] = useState(false);
  const [detectedLang, setDetectedLang] = useState<string>('');
  const [showDetect, setShowDetect] = useState(false);
  const [warnings, setWarnings] = useState<string[]>([]);
  const [quota, setQuota] = useState({ used: 0, limit: 150, remaining: 150 });

  // Auto-detect language
  const detectLanguage = async (text: string) => {
    try {
      const response = await axios.post('/api/v1/detect', { text });
      setDetectedLang(response.data.data.language);
      setSourceLang(response.data.data.language);
      i18n.changeLanguage(response.data.data.language);
    } catch (e) {
      console.error('Detection failed');
    }
  };

  // Translate text
  const handleTranslate = async () => {
    if (!text.trim()) return;
    setLoading(true);
    try {
      const response = await axios.post('/api/v1/translations', {
        text,
        source_language: sourceLang,
        target_language: targetLang,
        mode,
      }, {
        headers: { Authorization: `Bearer ${token}` }
      });
      setTranslated(response.data.data.translation.translated_text);
      setWarnings(response.data.data.warnings || []);
      setQuota(response.data.data.quota || { used: 0, limit: 150, remaining: 150 });
      dispatch(fetchTranslations());
    } catch (e: any) {
      console.error('Translation error:', e.response?.data || e.message);
    } finally {
      setLoading(false);
    }
  };

  // Swap languages
  const swapLanguages = () => {
    const temp = sourceLang;
    setSourceLang(targetLang);
    setTargetLang(temp);
  };

  // Copy to clipboard
  const copyToClipboard = async (text: string) => {
    try {
      await navigator.clipboard.writeText(text);
    } catch (e) {
      // fallback
      const textarea = document.createElement('textarea');
      textarea.value = text;
      document.body.appendChild(textarea);
      textarea.select();
      document.execCommand('copy');
      document.body.removeChild(textarea);
    }
  };

  useEffect(() => {
    if (text && !detectedLang) {
      detectLanguage(text);
    }
  }, [text, detectedLang]);

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('translation')}
        </Typography>

        {/* Language selectors */}
        <Grid container spacing={2} mxn={2}>
          <Grid item xs={6}>
            <Box sx={{ mb: 2 }}>
              <Typography variant="subtitle1" component="p">
                {t('source_language')}:
              </Typography>
              <Box sx={{ pl: 1 }}>
                <Chip
                  label={detectedLang || 'auto'}
                  avatar={<Avatar sx={{ bgcolor: '#e0e0e0' }}>/</Avatar>}
                  onClick={() => setSourceLang('auto')}
                />
                {sourceLang !== 'auto' && (
                  <Chip
                    label={sourceLang}
                    avatar={<Avatar sx={{ bgcolor: '#e0e0e0' }}>{getLanguageInitial(sourceLang)}</Avatar>}
                    onClick={() => setSourceLang(sourceLang)}
                  />
                )}
              </Box>
            </Box>
          </Grid>
          <Grid item xs={6} sx={{ textAlign: 'right' }}>
            <Box sx={{ mb: 2 }}>
              <Typography variant="subtitle1" component="p">
                {t('target_language')}:
              </Typography>
              <Box sx={{ pl: 1 }}>
                <Chip
                  label={targetLang}
                  avatar={<Avatar sx={{ bgcolor: '#e0e0e0' }}>{getLanguageInitial(targetLang)}</Avatar>}
                  onClick={() => swapLanguages()}
                />
              </Box>
            </Box>
          </Grid>
        </Grid>

        {/* Mode selector */}
        <Grid container sx={{ mt: 3, mb: 3 }}>
          {['standard', 'formal', 'informal', 'professional', 'casual'].map((m) => (
            <Grid item xs={20} key={m}>
              <Chip
                label={t(`mode.${m}`)}
                onClick={() => setMode(m)}
                sx={{ sx: { color: mode === m ? '#fff' : '#000', background: mode === m ? '#673ab7' : '#e0e0e0' }}}
              />
            </Grid>
          ))}
        </Grid>

        {/* Text input */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={4}>
            <Typography variant="subtitle1" component="p">
              {t('source_text')}
              {detectedLang && <span style={{ color: 'red', marginLeft: 2 }}>({t(`language.${detectedLang}`)})</span>}
            </Typography>
          </Grid>
          <Grid item xs={8}>
            <InputBase
              placeholder={t('enter_text')}
              value={text}
              onChange={(e) => {
                setText(e.target.value);
                i18n.changeLanguage('en'); // reset when pasting new text
              }}
              sx={{ sx: { borderRadius: 8, height: 56, fontSize: 16 } }}
            </InputBase>
          </Grid>
        </Grid>

        {/* Translate button */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12} sx={{ textAlign: 'right' }}>
            <Button
              variant="contained"
              sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, height: 48, mx: 2 }}
              disabled={!text.trim() || loading}
              onClick={handleTranslate}
            >
              {loading ? (
                <LinearProgress size={24} sx={{ marginLeft: 8 }} />
              ) : (
                <Typography variant="body1">{t('translate')}</Typography>
              )}
            </Button>
          </Grid>
        </Grid>

        {/* Translated output */}
        {translated && (
          <Grid container>
            <Grid item xs={12}>
              <Card sx={{ p: 3, marginTop: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('translated_text')}
                    {detectedLang && <Chip label={detectedLang} size="small" /> }
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap' }}>
                    {translated}
                  </Typography>
                  {warnings.length > 0 && (
                    <Alert severity="warning">
                      <AlertTitle>{t('warnings')}</AlertTitle>
                      <AlertText>{warnings.map((w, i) => `${i + 1}. ${w}`).join('. ')}</AlertText>
                    </Alert>
                  )}
                  <Box sx={{ mt: 2, display: 'flex', gap: 2 }}>
                    <Button
                      variant="text"
                      size="small"
                      onClick={() => copyToClipboard(translated)}
                    >
                      {t('copy')}
                    </Button>
                    <Button
                      variant="text"
                      size="small"
                      onClick={() => {
                        const utterance = new SpeechSynthesisUtterance(translated);
                        utterance.lang = targetLang;
                        window.speechSynthesis.speak(utterance);
                      }}
                    >
                      {t('speak')}
                    </Button>
                  </Box>
                </CardContent>
              </Card>
            </Grid>
          </Grid>
        )}

        {/* Quota info */}
        {quota && (
          <Grid container sx={{ mt: 3, fontSize: 12 }}>
            <Grid item xs={6}>
              <Typography color="text.secondary">
                {t('quota_used', { used: quota.used, limit: quota.limit })}
              </Typography>
            </Grid>
            <Grid item xs={6} sx={{ textAlign: 'right' }}>
              <Typography color="text.secondary">
                {t('quota_remaining', { remaining: quota.remaining })}
              </Typography>
            </Grid>
          </Grid>
        )}
      </Paper>
    </Container>
  );
};

export default TranslationWorkspace;

function getLanguageInitial(code: string): string {
  const map: Record<string, string> = {
    'en': 'E', 'km': 'ក', 'fr': 'F', 'de': 'D', 'es': 'E', 'zh-CN': 'Z', 'zh-TW': 'Z',
    'ja': 'J', 'ko': 'K', 'th': 'T', 'vi': 'V', 'ar': 'A', 'pt': 'P', 'ru': 'R',
  };
  return map[code] || code.substring(0, 1).toUpperCase();
}
