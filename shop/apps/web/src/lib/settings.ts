import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import type { PublicSettings } from './types';

export function useSettings() {
  return useQuery({ queryKey: ['settings'], queryFn: () => api<PublicSettings>('/settings'), staleTime: 5 * 60_000 });
}

/** False when the shop hides its prices ("prix sur demande", set from the POS). */
export function useShowPrices(): boolean {
  const { data } = useSettings();
  return data?.show_prices !== '0';
}
