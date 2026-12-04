import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import type { PublicSettings } from './types';

export function useSettings() {
  return useQuery({ queryKey: ['settings'], queryFn: () => api<PublicSettings>('/settings'), staleTime: 5 * 60_000 });
}
