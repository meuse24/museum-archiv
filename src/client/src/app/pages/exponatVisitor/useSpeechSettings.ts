import { useEffect, useState } from 'react';

const STORAGE_KEYS = {
  voice: 'tts_voice',
  rate: 'tts_rate',
  pitch: 'tts_pitch',
  volume: 'tts_volume',
};

export type SpeechSettings = {
  voiceName: string;
  rate: number;
  pitch: number;
  volume: number;
};

const DEFAULT_SETTINGS: SpeechSettings = {
  voiceName: '',
  rate: 0.9,
  pitch: 1.0,
  volume: 1.0,
};

export function useSpeechSettings() {
  const [settings, setSettings] = useState<SpeechSettings>(() => {
    if (typeof window === 'undefined') return DEFAULT_SETTINGS;
    try {
      const rate = localStorage.getItem(STORAGE_KEYS.rate);
      const pitch = localStorage.getItem(STORAGE_KEYS.pitch);
      const volume = localStorage.getItem(STORAGE_KEYS.volume);
      const voiceName = localStorage.getItem(STORAGE_KEYS.voice);
      return {
        ...DEFAULT_SETTINGS,
        rate: rate ? Number(rate) : DEFAULT_SETTINGS.rate,
        pitch: pitch ? Number(pitch) : DEFAULT_SETTINGS.pitch,
        volume: volume ? Number(volume) : DEFAULT_SETTINGS.volume,
        voiceName: voiceName || DEFAULT_SETTINGS.voiceName,
      };
    } catch {
      return DEFAULT_SETTINGS;
    }
  });

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEYS.rate, String(settings.rate));
      localStorage.setItem(STORAGE_KEYS.pitch, String(settings.pitch));
      localStorage.setItem(STORAGE_KEYS.volume, String(settings.volume));
      if (settings.voiceName) {
        localStorage.setItem(STORAGE_KEYS.voice, settings.voiceName);
      }
    } catch {
      // ignore localStorage errors
    }
  }, [settings]);

  return { settings, setSettings };
}
