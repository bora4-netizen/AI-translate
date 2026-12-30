import * as React from 'react';
import { BrowserRouter as Router, Routes, Route, useRoutes } from 'react-router-dom';
import { App } from './App';
import { TranslationWorkspace } from './components/translation/TranslationWorkspace';
import { VoiceWorkspace } from './components/voice/VoiceWorkspace';
import { ImageWorkspace } from './components/image/ImageWorkspace';
import { DocumentWorkspace } from './components/document/DocumentWorkspace';
import { AssistantWorkspace } from './components/assistant/AssistantWorkspace';
import { HistoryPage } from './pages/HistoryPage';
import { FavoritesPage } from './pages/FavoritesPage';
import { SettingsPage } from './pages/SettingsPage';
import { AuthPage } from './pages/AuthPage';
import { AdminDashboard } from './pages/AdminDashboard';

const router = () => {
  return (
    <Router>
      <App />
      <Routes>
        <Route path="/" element={<TranslationWorkspace />} />
        <Route path="/voice" element={<VoiceWorkspace />} />
        <Route path="/image" element={<ImageWorkspace />} />
        <Route path="/document" element={<DocumentWorkspace />} />
        <Route path="/assistant" element={<AssistantWorkspace />} />
        <Route path="/history" element={<HistoryPage />} />
        <Route path="/favorites" element={<FavoritesPage />} />
        <Route path="/settings" element={<SettingsPage />} />
        <Route path="/auth" element={<AuthPage />} />
        <Route path="/admin" element={<AdminDashboard />} />
      </Routes>
    </Router>
  );
};

export default router;
