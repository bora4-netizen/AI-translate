import * as React from 'react';
import {
  Box, Container, Paper, Grid, Typography, Button, Avatar, Chip,
  LinearProgress, Alert, AlertTitle, AlertText, Select, MenuItem,
  TextField, Table, TableRow, TableCell, TableHead, IconButton
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

const AdminDashboard: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [page, setPage] = useState<'overview' | 'users' | 'languages' | 'providers' | 'settings' | 'usage' | 'feedback' | 'audit'>('overview');
  const [users, setUsers] = useState<any[]>([]);
  const [languages, setLanguages] = useState<any[]>([]);
  const [providers, setProviders] = useState<any[]>([]);
  const [settings, setSettings] = useState<any>(null);
  const [usage, setUsage] = useState<any[]>([]);
  const [feedbacks, setFeedbacks] = useState<any[]>([]);
  const [auditLogs, setAuditLogs] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [deleteTarget, setDeleteTarget] = useState<any>(null);

  // Load data based on page
  useEffect(() => {
    const load = async () => {
      setLoading(true);
      try {
        switch (page) {
          case 'overview':
            await Promise.all([
              axios.get('/api/v1/admin/overview', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
              axios.get('/api/v1/admin/users', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
              axios.get('/api/v1/admin/languages', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
              axios.get('/api/v1/admin/providers', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
              axios.get('/api/v1/admin/settings', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
              axios.get('/api/v1/admin/usage', {
                headers: { Authorization: 'Bearer dummy-token' }
              }),
            ]);
            break;
          case 'users':
            const ur = await axios.get('/api/v1/admin/users', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setUsers(ur.data.data || []);
            break;
          case 'languages':
            const lr = await axios.get('/api/v1/admin/languages', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setLanguages(lr.data.data || []);
            break;
          case 'providers':
            const pr = await axios.get('/api/v1/admin/providers', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setProviders(pr.data.data || []);
            break;
          case 'settings':
            const sr = await axios.get('/api/v1/admin/settings', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setSettings(sr.data.data);
            break;
          case 'usage':
            const ur2 = await axios.get('/api/v1/admin/usage', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setUsage(ur2.data.data || []);
            break;
          case 'feedback':
            const fr = await axios.get('/api/v1/admin/feedback', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setFeedbacks(fr.data.data || []);
            break;
          case 'audit':
            const ar = await axios.get('/api/v1/admin/audit-logs', {
              headers: { Authorization: 'Bearer dummy-token' }
            });
            setAuditLogs(ar.data.data || []);
            break;
        }
      } catch (e) {
        console.error('Admin data load error:', e);
      } finally {
        setLoading(false);
      }
    };
    load();
  }, [page]);

  // Delete user
  const handleDeleteUser = async (userId: string) => {
    if (confirm(t('confirm_delete_user'))) {
      try {
        await axios.delete(`/api/v1/admin/users/${userId}`, {
          headers: { Authorization: 'Bearer dummy-token' }
        });
        // Remove from local state
        setUsers(users.filter((u: any) => u.id !== userId));
      } catch (e) {
        console.error('Delete user error:', e);
      }
    }
  };

  // Toggle language active
  const toggleLanguageActive = async (languageId: string, isActive: boolean) => {
    try {
      await axios.patch(`/api/v1/admin/languages/${languageId}`, {
        is_active: !isActive,
      }, {
        headers: { Authorization: 'Bearer dummy-token' }
      });
      // Refresh languages
      const lr = await axios.get('/api/v1/admin/languages', {
        headers: { Authorization: 'Bearer dummy-token' }
      });
      setLanguages(lr.data.data || []);
    } catch (e) {
      console.error('Toggle language error:', e);
    }
  };

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Toolbar>
          <Typography variant="h6">{t('admin_dashboard')}</Typography>
          <Button color="inherit" onClick={() => setPage('overview')}>
            {t('overview')}
          </Button>
          <Button color="inherit" onClick={() => setPage('users')}>
            {t('users')}
          </Button>
          <Button color="inherit" onClick={() => setPage('languages')}>
            {t('languages')}
          </Button>
          <Button color="inherit" onClick={() => setPage('providers')}>
            {t('providers')}
          </Button>
          <Button color="inherit" onClick={() => setPage('settings')}>
            {t('settings')}
          </Button>
          <Button color="inherit" onClick={() => setPage('usage')}>
            {t('usage')}
          </Button>
          <Button color="inherit" onClick={() => setPage('feedback')}>
            {t('feedback')}
          </Button>
          <Button color="inherit" onClick={() => setPage('audit')}>
            {t('audit_logs')}
          </Button>
        </Toolbar>

        {page === 'overview' && (
          <Grid container sx={{ mb: 3 }}>
            <Grid item xs={6}>
              <Typography variant="body1">{t('total_users')}</Typography>
            </Grid>
            <Grid item xs={6} sx={{ textAlign: 'right' }}>
              <Typography variant="h6" sx={{ color: '#673ab7' }}>{users.length}</Typography>
            </Grid>
          </Grid>
          <Grid container>
            <Grid item xs={6}>
              <Typography variant="body1">{t('total_translations')}</Typography>
            </Grid>
            <Grid item xs={6} sx={{ textAlign: 'right' }}>
              {/* Would need to fetch translation count */}
              <Typography variant="h6" sx={{ color: '#673ab7' }}>0</Typography>
            </Grid>
          </Grid>
        )}

        {page === 'users' && (
          <Grid container>
            {loading ? (
              <LinearProgress />
            ) : (
              <Box sx={{ maxHeight: '400px', overflowY: 'auto' }}>
                {users.length === 0 ? (
                  <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                    {t('no_users')}
                  </Typography>
                ) : (
                  users.map((user: any) => (
                    <Box key={user.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                      <Grid container>
                        <Grid item xs={3}>
                          <Avatar>{user.name?.split(' ')[0] || 'U'}</Avatar>
                        </Grid>
                        <Grid item xs={5}>
                          <Typography variant="body2">{user.email}</Typography>
                        </Grid>
                        <Grid item xs={4} sx={{ textAlign: 'right' }}>
                          {user.role === 'admin' ? t('admin') : t('user')}
                        </Grid>
                      </Grid>
                      <Box sx={{ mt: 2, display: 'flex', justifyContent: 'between' }}>
                        <Button
                          variant="text"
                          size="small"
                          sx={{ flexGrow: 1 }}
                          onClick={() => {/* view user */}}
                        >
                          {t(view)}
                        </Button>
                        <Button
                          variant="text"
                          size="small"
                          sx={{ flexGrow: 1, marginLeft: 2 }}
                          onClick={() => handleDeleteUser(user.id)}
                        >
                          {t(delete)}
                        </Button>
                      </Box>
                    </Box>
                  ))
                )}
              </Box>
            )}
          </Grid>
        )}

        {page === 'languages' && (
          <Grid container>
            {loading ? (
              <LinearProgress />
            ) : (
              <Box sx={{ maxHeight: '400px', overflowY: 'auto' }}>
                {languages.length === 0 ? (
                  <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                    {t('no_languages')}
                  </Typography>
                ) : (
                  languages.map((lang: any) => (
                    <Box key={lang.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                      <Grid container>
                        <Grid item xs={3}>
                          <Chip label={lang.code} size="small" />
                        </Grid>
                        <Grid item xs={5}>
                          <Typography variant="body2">
                            {lang.native_name || lang.name}
                          </Typography>
                        </Grid>
                        <Grid item xs={4} sx={{ textAlign: 'right' }}>
                          {lang.is_active ? t('active') : t('inactive')}
                        </Grid>
                      </Grid>
                      <Box sx={{ mt: 2, display: 'flex', justifyContent: 'between' }}>
                        <Button
                          variant="text"
                          size="small"
                          sx={{ flexGrow: 1 }}
                          onClick={() => {/* edit */}}
                        >
                          {t(edit)}
                        </Button>
                        <Button
                          variant="text"
                          size="small"
                          sx={{ flexGrow: 1, marginLeft: 2 }}
                          onClick={() => toggleLanguageActive(lang.id, lang.is_active)}
                        >
                          {lang.is_active ? t(deactivate) : t(activate)}
                        </Button>
                      </Box>
                    </Box>
                  ))
                )}
              </Box>
            )}
          </Grid>
        )}

        {page === 'providers' && (
          <Grid container>
            {loading ? (
              <LinearProgress />
            ) : (
              <Box sx={{ maxHeight: '400px', overflowY: 'auto' }}>
                {providers.length === 0 ? (
                  <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                    {t('no_providers')}
                  </Typography>
                ) : (
                  providers.map((provider: any) => (
                    <Box key={provider.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                      <Grid container>
                        <Grid item xs={3}>
                          <Chip label={provider.name} size="small" />
                        </Grid>
                        <Grid item xs={5}>
                          <Typography variant="body2">
                            {provider.configured ? t('configured') : t('not_configured')}
                          </Typography>
                        </Grid>
                        <Grid item xs={4} sx={{ textAlign: 'right' }}>
                          {provider.name}
                        </Grid>
                      </Grid>
                    </Box>
                  ))
                )}
              </Box>
            )}
          </Grid>
        )}

        {page === 'settings' && settings && (
          <Grid container>
            <Grid item xs={12}>
              <Typography variant="subtitle1">{t('features')}</Typography>
            </Grid>
            {Object.entries(settings.features || {}).map(([key, value]: any) => (
              <Grid item xs={6} key={key}>
                <Box sx={{ p: 1 }}>
                  <Typography variant="body2">
                    {t(`feature.${key}`)}: {value ? t('enabled') : t('disabled')}
                  </Typography>
                </Box>
              </Grid>
            ))}
            <Grid item xs={12}>
              <Typography variant="subtitle1">{t('quotas')}</Typography>
            </Grid>
            {Object.entries(settings.quotas?.guest || {}).map(([key, value]: any) => (
              <Grid item xs={6} key={key}>
                <Box sx={{ p: 1 }}>
                  <Typography variant="body2">
                    {t(`quota.guest.${key}`)}: {value}
                  </Typography>
                </Box>
              </Grid>
            ))}
            {Object.entries(settings.quotas?.user || {}).map(([key, value]: any) => (
              <Grid item xs={6} key={key}>
                <Box sx={{ p: 1 }}>
                  <Typography variant="body2">
                    {t(`quota.user.${key}`)}: {value}
                  </Typography>
                </Box>
              </Grid>
            ))}
          </Grid>
        )}

        {page === 'usage' && (
          <Grid container>
            {usage.length > 0 ? (
              usage.map((u: any) => (
                <Box key={u.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                  <Typography variant="body2">
                    {u.feature}: {u.status}
                  </Typography>
                </Box>
              ))
            ) : (
              <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                {t('no_usage')}
              </Typography>
            )}
          </Grid>
        )}

        {page === 'feedback' && (
          <Grid container>
            {feedbacks.length > 0 ? (
              feedbacks.map((f: any) => (
                <Box key={f.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                  <Grid container>
                    <Grid item xs={3}>
                      <Typography variant="body2">{f.category}</Typography>
                    </Grid>
                    <Grid item xs={7}>
                      <Typography variant="body1" sx={{ whiteSpace: 'pre-wrap' }}>
                        {f.message.substring(0, 100)}{f.message.length > 100 ? '...' : ''}
                      </Typography>
                    </Grid>
                    <Grid item xs={2} sx={{ textAlign: 'right' }}>
                      <Typography variant="body2">{f.status}</Typography>
                    </Grid>
                  </Grid>
                  <Typography variant="caption" sx={{ color: 'text.secondary', mt: 2 }}>
                    {f.created_at}
                  </Typography>
                </Box>
              ))
            ) : (
              <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                {t('no_feedbacks')}
              </Typography>
            )}
          </Grid>
        )}

        {page === 'audit' && (
          <Grid container>
            {auditLogs.length > 0 ? (
              auditLogs.map((a: any) => (
                <Box key={a.id} sx={{ p: 2, borderBottom: '1px solid #eee' }}>
                  <Grid container>
                    <Grid item xs={3}>
                      <Typography variant="caption">{a.action}</Typography>
                    </Grid>
                    <Grid item xs={5}>
                      <Typography variant="caption">{a.user_name || 'System'}</Typography>
                    </Grid>
                    <Grid item xs={4} sx={{ textAlign: 'right' }}>
                      <Typography variant="caption">{a.created_at}</Typography>
                    </Grid>
                  </Grid>
                </Box>
              ))
            ) : (
              <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                {t('no_audit_logs')}
              </Typography>
            )}
          </Grid>
        )}
      </Paper>
    </Container>
  );
};

export default AdminDashboard;
