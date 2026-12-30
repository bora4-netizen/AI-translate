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

const AssistantWorkspace: React.FC = () => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [conversations, setConversations] = useState<Array<{id: string; title: string; messages_count: number}>>([]);
  const [selectedConversation, setSelectedConversation] = useState<{id: string} | null>(null);
  const [messages, setMessages] = useState<Array<{role: string; content: string}>>([]);
  const [newMessage, setNewMessage] = useState<string>('');
  const [loading, setLoading] = useState(false);
  const [showNewConversation, setShowNewConversation] = useState(false);
  const [isTyping, setIsTyping] = useState(false);

  const loadConversations = async () => {
    try {
      const response = await axios.get('/api/v1/assistant/conversations', {
        headers: { Authorization: 'Bearer dummy-token' }
      });
      setConversations(response.data.data || []);
    } catch (e) {
      console.error('Load conversations error:', e);
    }
  };

  const createConversation = async () => {
    try {
      const response = await axios.post('/api/v1/assistant/conversations', {}, {
        headers: { Authorization: 'Bearer dummy-token' }
      });
      const id = response.data.data.id;
      setSelectedConversation({ id });
      loadConversations();
      return id;
    } catch (e) {
      console.error('Create conversation error:', e);
    }
  };

  const sendMessage = async () => {
    if (!newMessage.trim()) return;
    setIsTyping(true);
    setUserMessage('');

    try {
      const response = await axios.post(`/api/v1/assistant/conversations/${selectedConversation?.id}/messages`, {
        message: newMessage,
      }, {
        headers: { Authorization: 'Bearer dummy-token' }
      });
      setMessages(prev => [...prev, { role: 'user', content: newMessage }]);
      setMessages(prev => [...prev, { role: 'assistant', content: response.data.data.assistant_message.content }]);
    } catch (e: any) {
      console.error('Send message error:', e.response?.data);
    } finally {
      setIsTyping(false);
    }
  };

  useEffect(() => {
    loadConversations();
  }, []);

  return (
    <Container sx={{ pt: 80, pb: 32 }}>
      <Paper sx={{ p: 3, margin: 3, maxWidth: 900 }}>
        <Typography variant="h5" component="h2" sx={{ mb: 3 }}>
          {t('ai_assistant')}
        </Typography>

        {/* Conversations list */}
        <Grid container sx={{ mb: 3, height: '250px', overflowY: 'auto' }}>
          {conversations.length === 0 ? (
            <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary' }}>
              {t('no_conversations')}
            </Typography>
          ) : (
            conversations.map((conv) => (
              <Button
                key={conv.id}
                variant="text"
                sx={{ display: 'flex', alignItems: 'center', gap: 2, width: '100%' }}
                onClick={() => setSelectedConversation({ id: conv.id })}
              >
                <Typography variant="body2">{conv.title || 'New conversation'}</Typography>
                <Chip size="small" label={conv.messages_count} />
              </Button>
            ))
          )}
        </Grid>

        {/* Chat area - shown when conversation selected */}
        {selectedConversation && (
          <Grid container sx={{ flexGrow: 1, mb: 3 }}>
            {/* Messages */}
            <Grid item xs={12} sx={{ flexGrow: 1, overflowY: 'auto', paddingRight: 8 }}>
              {messages.length === 0 ? (
                <Typography variant="body1" sx={{ textAlign: 'center', color: 'text.secondary', py: 4 }}>
                  {t('start_conversation')}
                </Typography>
              ) : (
                messages.map((msg, index) => (
                  <Box key={index} sx={{
                    display: 'flex',
                    justifyContent: msg.role === 'user' ? 'flex-end' : 'flex-start',
                    marginBottom: 12,
                    maxWidth: '80%',
                  }}>
                    <Box sx={{ px: 8, py: 4, borderRadius: 12, background: msg.role === 'user' ? '#673ab7' : '#e0e0e0', color: msg.role === 'user' ? '#fff' : '#000' }}>
                      {msg.content}
                    </Box>
                  </Box>
                ))
              )}
            </Grid>

            {/* Input area */}
            <Grid item xs={12} sx={{ display: 'flex', gap: 8, marginTop: 8 }}>
              <InputBase
                placeholder={t('enter_message')}
                value={userMessage}
                onChange={(e) => setUserMessage(e.target.value)}
                sx={{ flexGrow: 1, borderRadius: 8, height: 40, fontSize: 16 }}
              />
              <Button
                variant="contained"
                sx={{ bg: '#673ab7', color: '#fff', borderRadius: 8, minWidth: 80, height: 40 }}
                onClick={sendMessage}
                disabled={!newMessage.trim() || isTyping}
              >
                {isTyping ? (
                  <LinearProgress size={20} sx={{ marginLeft: 4 }} />
                ) : (
                  <Typography variant="body1">{t('send')}</Typography>
                )}
              </Button>
            </Grid>
          </Grid>
        )}

        {/* New conversation button */}
        {!selectedConversation && (
          <Box sx={{ textAlign: 'center', py: 4 }}>
            <Button
              variant="outlined"
              onClick={createConversation}
              sx={{ width: 'fit-content' }}
            >
              {t('new_conversation')}
            </Button>
          </Box>
        )}
      </Paper>
    </Container>
  );
};

export default AssistantWorkspace;
