import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText, Drawer, DrawerProps
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const DocumentWorkspace: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [documentUrl, setDocumentUrl] = useState<string>('');
  const [documentName, setDocumentName] = useState<string>('');
  const [translationProgress, setTranslationProgress] = useState(0);
  const [translationStatus, setTranslationStatus] = useState<'pending' | 'processing' | 'completed' | 'failed'>('pending');
  const [translatedTextPreview, setTranslatedTextPreview] = useState<string>('');
  const [downloadUrl, setDownloadUrl] = useState<string>('');

  const uploadDocument = async (file: File) => {
    const formData = new FormData();
    formData.append('document', file);
    formData.append('target_language', 'km');

    setTranslationStatus('processing');
    setTranslationProgress(0);

    try {
      const response = await axios.post('/api/v1/documents/translate', formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      });

      setDocumentName(file.name);
      setTranslationStatus('completed');
      setTranslationProgress(100);
      setTranslatedTextPreview(response.data.data.preview || '');
      setDownloadUrl(response.data.data.download_url);
    } catch (e: any) {
      console.error('Document translate error:', e.response?.data);
      setTranslationStatus('failed');
    }
  };

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('document_translation')}
        </Typography>

        {/* Upload section */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Box component="div" sx={{ border: '1px dashed #ccc', borderRadius: 8, p: 4, minHeight: 150 }}>
              {documentUrl ? (
                <a href={documentUrl} target="_blank" rel="noopener noreferrer">
                  <Typography variant="body1" sx={{ color: '#1976d2' }}>
                    {t('download_translated_document')}
                  </Typography>
                </a>
              ) : (
                <Typography variant="subtitle1" color="text.secondary">
                  {t('drag_document_here')}
                </Typography>
              )}
            </Box>
          </Grid>

          <Grid item xs={12}>
            <Button
              variant="outlined"
              onClick={() => setDrawerOpen(true)}
              sx={{ width: '100%' }}
            >
              {t('upload_document')}
            </Button>
          </Grid>
        </Grid>

        {/* Progress & Status */}
        {translationStatus !== 'pending' && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={6}>
              <Typography variant="body1">{t(`status.${translationStatus}`)}</Typography>
            </Grid>
            <Grid item xs={6} sx={{ textAlign: 'right' }}>
              {translationProgress > 0 && (
                <LinearProgress value={translationProgress} size={24} />
              )}
            </Grid>
          </Grid>
        )}

        {/* Translation preview */}
        {translatedTextPreview && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={12}>
              <Card sx={{ p: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('preview')}
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap', color: '#555' }}>
                    {translatedTextPreview.substring(0, 500)}{translatedTextPreview.length > 500 ? '...' : ''}
                  </Typography>
                </CardContent>
              </Card>
            </Grid>
          </Grid>
        )}

        {/* Download button */}
        {downloadUrl && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={12}>
              <Box sx={{ textAlign: 'center' }}>
                <Button
                  variant="contained"
                  sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, width: '100%', height: 48 }}
                  onClick={() => window.open(downloadUrl, '_blank')}
                >
                  {t('download_translated_document')}
                </Button>
              </Box>
            </Grid>
          </Grid>
        )}
      </Paper>

      {/* Drawer for document upload */}
      <Drawer
        anchor="left"
        open={drawerOpen}
        onClose={() => setDrawerOpen(false)}
        ModalProps={{ keepMounted: true }}
      >
        <DrawerProps sx={{ p: 3 }}>
          <Box sx={{ border: '1px solid #e0e0e0', borderRadius: 4, p: 3 }}>
            <Typography variant="h6" sx={{ mb: 3 }}>
              {t('upload_document')}
            </Typography>
            <input
              type="file"
              accept=".pdf,.docx,.txt,.pptx,.xlsx"
              onChange={(e) => {
                const file = e.target.files[0];
                if (file) {
                  uploadDocument(file);
                }
                setDrawerOpen(false);
              }}
              sx={{ display: 'none' }}
            />
            <Button
              variant="outlined"
              onClick={() => setDrawerOpen(false)}
              sx={{ mt: 2, width: '100%' }}
            >
              {t('cancel')}
            </Button>
          </Box>
        </DrawerProps>
      </Drawer>
    </Container>
  );
};

export default DocumentWorkspace;
