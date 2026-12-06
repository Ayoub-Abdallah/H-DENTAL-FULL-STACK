import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';

/**
 * H Dental assistant chat. The assistant runs with the shop (Cloudflare) and is configured and
 * consulted from the POS (Assistant IA): settings, knowledge base, conversations and replies.
 * The widget follows the shop language (<html lang>) and is hidden on /admin and on the
 * full-screen sign-in pages. It only shows when the chat is enabled in the POS.
 */
const HIDDEN_PREFIXES = ['/admin', '/connexion', '/inscription', '/mot-de-passe-oublie'];

export function PosChat() {
  const { pathname } = useLocation();
  const hidden = HIDDEN_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(prefix + '/'));

  useEffect(() => {
    if (hidden || document.getElementById('hdental-chat-loader')) return;
    const script = document.createElement('script');
    script.id = 'hdental-chat-loader';
    script.src = '/hdental-chat.js';
    script.defer = true;
    script.dataset.key = 'site';
    script.dataset.api = '/api/chat';
    document.body.appendChild(script);
  }, [hidden]);

  useEffect(() => {
    const host = document.getElementById('hdental-chat');
    if (host) host.style.display = hidden ? 'none' : '';
  }, [hidden]);

  return null;
}
