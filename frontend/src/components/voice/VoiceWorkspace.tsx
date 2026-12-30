import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const VoiceWorkspace: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [recording, setRecording] = useState(false);
  const [processing, setProcessing] = useState(false);
  const [transcript, setTranscript] = useState<string>('');
  const [translation, setTranslation] = useState<string>('');
  const [targetLang, setTargetLang] = useState('km');
  const [mode, setMode] = useState<'single' | 'conversation'>('single');
  const [speakerLabel, setSpeakerLabel] = useState<string>('Speaker A');
  const [sessionUuid, setSessionUuid] = useState<string>('');
  const [voiceUrl, setVoiceUrl] = useState<string>('');

  const [uploadProgress, setUploadProgress] = useState(0);

  const recordRef = useRef<MediaRecorder | null>(null);
  const streamRef = useRef<MediaStream | null>(null);

  const startRecording = async () => {
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      streamRef.current = stream;
      const recorder = new MediaRecorder(stream, { mimeType: 'audio/webm' });
      recordRef.current = recorder;

      recorder.ondataavailable = (e) => {
        if (e.data.size > 0) {
          const formData = new FormData();
          formData.append('audio', e.data, 'recording.webm');
          formData.append('target_language', targetLang);
          formData.append('mode', mode);
          if (speakerLabel) formData.append('speaker_label', speakerLabel);
          if (sessionUuid) formData.append('session_uuid', sessionUuid);

          axios.post('/api/v1/voice/translate', formData, {
            headers: { 'Content-Type': 'multipart/form-data' }
          })
            .then(response => {
              setTranscript(response.data.data.record.transcript);
              setTranslation(response.data.data.record.translated_text);
              setVoiceUrl(response.data.data.record.output_url);
            })
            .catch(e => {
              console.error('Voice translate error:', e.response?.data);
            });
        }
      };

      recorder.start();
      setRecording(true);
    } catch (e) {
      console.error('Microphone access failed:', e);
    }
  };

  const stopRecording = () => {
    if (recordRef.current) {
      recordRef.current.stop();
      setRecording(false);
    }
  };

  useEffect(() => {
    if (!recording && transcript) {
      setProcessing(false);
    }
  }, [recording, transcript]);

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('voice_translation')}
        </Typography>

        {/* Mode selector */}
        <Grid container sx={{ mb: 3 }}>
          {['single', 'conversation'].map((m) => (
            <Grid item xs={50} key={m}>
              <Chip
                label={t(`mode.${m}`)}
                onClick={() => setMode(m)}
                sx={{ sx: { color: mode === m ? '#fff' : '#000', background: mode === m ? '#673ab7' : '#e0e0e0' }}}
              />
            </Grid>
          ))}
        </Grid>

        {/* Language selector */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={50}>
            <Typography variant="subtitle1" component="p">
              {t('target_language')}:
            </Typography>
            <Chip
              label={targetLang}
              avatar={<Avatar sx={{ bgcolor: '#e0e0e0' }}>{getLanguageInitial(targetLang)}</Avatar>}
            />
          </Grid>
          <Grid item xs={50} sx={{ textAlign: 'right' }}>
            <Button
              variant="outlined"
              onClick={() => swapLanguagesVoice()}
              sx={{ width: '100%' }}
            >
              {t('swap')}
            </Button>
          </Grid>
        </Grid>

        {/* Recording area */}
        <Grid container sx={{ mb: 3, border: '1px dashed #ccc', borderRadius: 8, p: 4 }}>
          {recording ? (
            <Box sx={{ textAlign: 'center' }}>
              <Typography variant="h6" sx={{ color: '#f44336' }}>
                {t('recording')}
              </Typography>
              <LinearProgress />
              <Button
                variant="text"
                size="small"
                onClick={stopRecording}
                sx={{ mt: 2 }}
              >
                {t('stop')}
              </Button>
            </Box>
          ) : (
            <Box sx={{ textAlign: 'center' }}>
              <Button
                variant="contained"
                sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, height: 56, width: '100%' }}
                onClick={startRecording}
                disabled={processing}
              >
                {processing ? (
                  <LinearProgress size={24} sx={{ marginLeft: 8 }} />
                ) : (
                  <Typography variant="body1">{t('record')}</Typography>
                )}
              </Button>
              <Typography variant="subtitle2" color="text.secondary" sx={{ fontSize: 12, mt: 2 }}>
                {t('click_allow_mic')}
              </Typography>
            </Box>
          )}
        </Grid>

        {/* Transcript */}
        {transcript && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={12}>
              <Card sx={{ p: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('transcript')}
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap' }}>
                    {transcript}
                  </Typography>
                </CardContent>
              </Card>
            </Grid>
          </Grid>
        )}

        {/* Translation result */}
        {translation && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={12}>
              <Card sx={{ p: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('translation_result')}
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap' }}>
                    {translation}
                  </Typography>
                  <Box sx={{ mt: 2, display: 'flex', gap: 2 }}>
                    <Button
                      variant="text"
                      size="small"
                      onClick={() => {
                        navigator.clipboard.writeText(translation);
                      }}
                    >
                      {t('copy')}
                    </Button>
                    <Button
                      variant="text"
                      size="small"
                      onClick={() => {
                        if (voiceUrl) {
                          window.open(voiceUrl, '_blank');
                        }
                      }}
                    >
                      {t('download')}
                    </Button>
                  </Box>
                </CardContent>
              </Card>
            </Grid>
          </Grid>
        )}
      </Paper>
    </Container>
  );
};

function getLanguageInitial(code: string): string {
  const map: Record<string, string> = {
    'en': 'E', 'km': 'ក', 'fr': 'F', 'de': 'D', 'es': 'E', 'zh-CN': 'Z', 'zh-TW': 'Z',
    'ja': 'J', 'ko': 'K', 'th': 'T', 'vi': 'V', 'ar': 'A', 'pt': 'P', 'ru': 'R',
  };
  return map[code] || code.substring(0, 1).toUpperCase();
}

function swapLanguagesVoice() {
  // Simple swap logic - in real app would toggle source/target
}

export default VoiceWorkspace;
