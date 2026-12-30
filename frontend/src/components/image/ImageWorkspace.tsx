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

const ImageWorkspace: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [imageUrl, setImageUrl] = useState<string>('');
  const [originalText, setOriginalText] = useState<string>('');
  const [translatedText, setTranslatedText] = useState<string>('');
  const [ocrLoading, setOcrLoading] = useState(false);
  const [translateLoading, setTranslateLoading] = useState(false);
  const [blocks, setBlocks] = useState<Array<{translated_text: string; bbox: any}>>([]);
  const [downloadUrl, setDownloadUrl] = useState<string>('');

  const uploadImage = async (file: File) => {
    const formData = new FormData();
    formData.append('image', file);
    formData.append('target_language', 'km');

    setOcrLoading(true);
    try {
      const response = await axios.post('/api/v1/images/translate', formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      });
      setOriginalText(response.data.data.original_text);
      setTranslatedText(response.data.data.translated_text);
      setBlocks(response.data.data.blocks || []);
      setDownloadUrl(response.data.data.download_url);
    } catch (e: any) {
      console.error('Image translate error:', e.response?.data);
    } finally {
      setOcrLoading(false);
    }
  };

  const renderTranslatedImage = () => {
    if (!imageUrl || !blocks.length) return null;

    import('app/Services/TranslatedImageRenderer').then(
      module => {
        const renderer = new module.TranslatedImageRenderer;
        const svg = renderer.render(
          // In a real app, we'd fetch the original image bytes
          '',
          'image/png',
          800,
          600,
          blocks
        );
        setImageUrl(`data:image/svg+xml;base64,${btoa(svg)}`);
      }
    );
  };

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('image_translation')}
        </Typography>

        {/* Upload section */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            <Box component="div" sx={{ border: '1px dashed #ccc', borderRadius: 8, p: 4, textAlign: 'center', minHeight: 200 }}>
              {imageUrl ? (
                <img src={imageUrl} alt="translated" style={{ maxWidth: '100%', height: 'auto' }} />
              ) : (
                <Typography variant="subtitle1" color="text.secondary">
                  {t('drag_image_here')}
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
              {t('upload_image')}
            </Button>
          </Grid>
        </Grid>

        {/* OCR & Translation */}
        <Grid container sx={{ mb: 3 }}>
          <Grid item xs={12}>
            {originalText && (
              <Card sx={{ p: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('extracted_text')}
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap', color: '#555' }}>
                    {originalText}
                  </Typography>
                </CardContent>
              </Card>
            )}
            {translatedText && (
              <Card sx={{ p: 3, mt: 3 }}>
                <CardHeader>
                  <Typography variant="h6" component="h5">
                    {t('translated_text')}
                  </Typography>
                </CardHeader>
                <CardContent>
                  <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap' }}>
                    {translatedText}
                  </Typography>
                </CardContent>
              </Card>
            )}
          </Grid>
        </Grid>

        {/* Translated image preview */}
        {downloadUrl && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={12}>
              <Box sx={{ textAlign: 'center' }}>
                <Button
                  variant="contained"
                  sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, width: '100%', height: 48 }}
                  onClick={() => window.open(downloadUrl, '_blank')}
                >
                  {t('download_translated_image')}
                </Button>
              </Box>
            </Grid>
          </Grid>
        )}

        {/* OCR loading */}
        {ocrLoading && (
          <Grid container>
            <Grid item xs={12}>
              <LinearProgress />
              <Typography variant="subtitle2" sx={{ textAlign: 'center', mt: 2 }}>
                {t('processing_ocr')}
              </Typography>
            </Grid>
          </Grid>
        )}
      </Paper>

      {/* Drawer for image upload */}
      <Drawer
        anchor="left"
        open={drawerOpen}
        onClose={() => setDrawerOpen(false)}
        ModalProps={{ keepMounted: true }}
      >
        <DrawerProps sx={{ p: 3 }}>
          <Box sx={{ border: '1px solid #e0e0e0', borderRadius: 4, p: 3 }}>
            <Typography variant="h6" sx={{ mb: 3 }}>
              {t('upload_image')}
            </Typography>
            <input
              type="file"
              accept="image/*"
              onChange={(e) => {
                const file = e.target.files[0];
                if (file) {
                  uploadImage(file);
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

export default ImageWorkspace;
