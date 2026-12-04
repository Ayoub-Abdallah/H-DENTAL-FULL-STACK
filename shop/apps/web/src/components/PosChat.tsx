import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';

/**
 * H Dental assistant chat, served by the POS (catalogue, stock and prices come
 * from the POS). Enabled when both build variables are set:
 *   VITE_POS_URL       public address of the POS, e.g. https://pos.hdentalproducts.dz
 *   VITE_POS_CHAT_KEY  widget key shown in POS › Assistant IA › Réglages › Chat du site
 * The widget follows the shop language (<html lang>) and is hidden on /admin
 * and on the full-screen sign-in pages.
 */
const POS_URL = (import.meta.env.VITE_POS_URL || '').trim().replace(/\/+$/, '');
const CHAT_KEY = (import.meta.env.VITE_POS_CHAT_KEY || '').trim();
const HIDDEN_PREFIXES = ['/admin', '/connexion', '/inscription', '/mot-de-passe-oublie'];

export function PosChat() {
  const { pathname } = useLocation();
  const hidden = HIDDEN_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(prefix + '/'));

  useEffect(() => {
    if (!POS_URL || !CHAT_KEY || hidden || document.getElementById('hdental-chat-loader')) return;
    const script = document.createElement('script');
    script.id = 'hdental-chat-loader';
    script.src = `${POS_URL}/hdental-chat.js`;
    script.defer = true;
    script.dataset.key = CHAT_KEY;
    script.dataset.api = `${POS_URL}/api/hdental/public/chat`;
    document.body.appendChild(script);
  }, [hidden]);

  useEffect(() => {
    const host = document.getElementById('hdental-chat');
    if (host) host.style.display = hidden ? 'none' : '';
  }, [hidden]);

  return null;
}
