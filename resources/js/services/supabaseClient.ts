import { createClient } from '@supabase/supabase-js';

function readRuntimeConfig(key: 'VITE_SUPABASE_URL' | 'VITE_SUPABASE_ANON_KEY'): string | undefined {
  if (typeof window === 'undefined') {
    return undefined;
  }

  const value = (window as any)[key];
  return typeof value === 'string' && value.length > 0 ? value : undefined;
}

// Prefer runtime vars injected by Blade (production) over build-time Vite env (often local)
const supabaseUrl = readRuntimeConfig('VITE_SUPABASE_URL') ?? import.meta.env.VITE_SUPABASE_URL;
const supabaseAnonKey = readRuntimeConfig('VITE_SUPABASE_ANON_KEY') ?? import.meta.env.VITE_SUPABASE_ANON_KEY;

export function isSupabaseConfigured(): boolean {
  return Boolean(supabaseUrl && supabaseAnonKey);
}

export function isRealtimeAvailable(): boolean {
  if (!isSupabaseConfigured()) {
    return false;
  }

  const isLocalSupabase =
    supabaseUrl!.includes('127.0.0.1') || supabaseUrl!.includes('localhost');

  if (typeof window !== 'undefined' && isLocalSupabase) {
    const host = window.location.hostname;
    const onLocalApp = host === 'localhost' || host === '127.0.0.1';
    if (!onLocalApp) {
      return false;
    }
  }

  return true;
}

// Avoid crashing the SPA when Supabase is not configured (local / no photos).
export const supabase = isSupabaseConfigured()
    ? createClient(supabaseUrl!, supabaseAnonKey!)
    : (null as unknown as ReturnType<typeof createClient>);

export async function uploadImageToTaskitBucket(file: File): Promise<string> {
  const body = new FormData();
  body.append('image', file);
  const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
  const xsrf = document.cookie.split('; ').find(row => row.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  if (csrf) headers['X-CSRF-TOKEN'] = csrf;
  else if (xsrf) headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf);
  const response = await fetch('/media/task-images', { method: 'POST', credentials: 'same-origin', headers, body });
  if (!response.ok) throw new Error('Image upload failed.');
  const result = await response.json();
  return result.url;
}
