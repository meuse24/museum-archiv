import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import type { SpeechSettings } from './useSpeechSettings';
import { chunkText, getChunkSize, preprocessText } from './speechUtils';

type SpeechStatusColor = 'text.secondary' | 'error.main';

export function useSpeechSynthesis(settings: SpeechSettings, description?: string | null) {
  const [voices, setVoices] = useState<SpeechSynthesisVoice[]>([]);
  const [isSpeaking, setIsSpeaking] = useState(false);
  const [isPaused, setIsPaused] = useState(false);
  const [speechStatus, setSpeechStatus] = useState('');
  const [speechStatusColor, setSpeechStatusColor] = useState<SpeechStatusColor>('text.secondary');
  const [noVoices, setNoVoices] = useState(false);

  const utteranceRef = useRef<SpeechSynthesisUtterance | null>(null);
  const intentionalStopRef = useRef(false);
  const chunksRef = useRef<string[]>([]);
  const currentChunkIndexRef = useRef<number>(0);
  const speakTimeoutRef = useRef<number | null>(null);
  const speakChunkRef = useRef<((chunkIndex: number) => void) | null>(null);

  const speechAvailable = typeof window !== 'undefined' && 'speechSynthesis' in window;
  const ttsDisabled = !speechAvailable || noVoices;

  const germanVoices = useMemo(() => voices.filter((voice) => voice.lang.startsWith('de')), [voices]);
  const selectedVoice = useMemo(
    () => voices.find((voice) => voice.name === settings.voiceName) || null,
    [voices, settings.voiceName],
  );

  const loadVoices = useCallback(() => {
    if (!speechAvailable) return;
    const available = window.speechSynthesis.getVoices();
    if (available.length > 0) {
      setVoices(available);
    }
  }, [speechAvailable]);

  useEffect(() => {
    if (!speechAvailable) return;
    const handler = () => loadVoices();
    window.speechSynthesis.addEventListener('voiceschanged', handler);
    const initial = window.setTimeout(loadVoices, 0);
    const retry1 = window.setTimeout(loadVoices, 100);
    const retry2 = window.setTimeout(loadVoices, 500);
    return () => {
      window.speechSynthesis.removeEventListener('voiceschanged', handler);
      window.clearTimeout(initial);
      window.clearTimeout(retry1);
      window.clearTimeout(retry2);
    };
  }, [loadVoices, speechAvailable]);

  useEffect(() => {
    if (typeof window === 'undefined') return;
    const timer = window.setTimeout(() => {
      if (!speechAvailable) {
        setNoVoices(false);
        return;
      }
      setNoVoices(voices.length === 0);
    }, 1200);
    return () => window.clearTimeout(timer);
  }, [speechAvailable, voices.length]);

  useEffect(() => {
    return () => {
      if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
        if (window.speechSynthesis.speaking) {
          intentionalStopRef.current = true;
          window.speechSynthesis.cancel();
        }
      }
      chunksRef.current = [];
    };
  }, []);

  const speakChunk = useCallback(
    (chunkIndex: number) => {
      if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;

      // FIX: Check if stopped before processing
      if (intentionalStopRef.current) return;

      // Track current chunk index for resume functionality
      currentChunkIndexRef.current = chunkIndex;

      if (chunkIndex >= chunksRef.current.length) {
        // All chunks spoken
        setIsSpeaking(false);
        setIsPaused(false);
        setSpeechStatus('Fertig');
        setSpeechStatusColor('text.secondary');
        window.setTimeout(() => setSpeechStatus(''), 2000);
        return;
      }

      const synthesis = window.speechSynthesis;
      const chunk = chunksRef.current[chunkIndex];
      const utterance = new SpeechSynthesisUtterance(chunk);

      utterance.lang = 'de-DE';
      utterance.rate = settings.rate;
      utterance.pitch = settings.pitch;
      utterance.volume = settings.volume;
      if (selectedVoice) {
        utterance.voice = selectedVoice;
      }

      utterance.onstart = () => {
        if (chunksRef.current.length > 1) {
          setSpeechStatus(`Teil ${chunkIndex + 1} von ${chunksRef.current.length}`);
        } else {
          setSpeechStatus('Liest vor...');
        }
        setSpeechStatusColor('text.secondary');
      };

      utterance.onend = () => {
        // FIX: Check if stopped before speaking next chunk
        if (intentionalStopRef.current) {
          intentionalStopRef.current = false;
          return;
        }
        // Speak next chunk using ref to avoid React Compiler immutability warning
        speakChunkRef.current?.(chunkIndex + 1);
      };

      utterance.onerror = () => {
        setIsSpeaking(false);
        if (intentionalStopRef.current) {
          intentionalStopRef.current = false;
          return;
        }
        setSpeechStatus('Fehler beim Vorlesen');
        setSpeechStatusColor('error.main');
      };

      utteranceRef.current = utterance;
      // FIX: Store timer ID to prevent race condition on quick stop+resume
      speakTimeoutRef.current = window.setTimeout(() => {
        speakTimeoutRef.current = null;
        if (intentionalStopRef.current) return;
        synthesis.speak(utterance);
      }, 50);
    },
    [selectedVoice, settings.pitch, settings.rate, settings.volume],
  );

  // Update ref when speakChunk changes
  useEffect(() => {
    speakChunkRef.current = speakChunk;
  }, [speakChunk]);

  const speak = useCallback(
    (text?: string) => {
      if (!speechAvailable) return;
      const rawText = text || description || '';
      if (!rawText) {
        setSpeechStatus('Keine Beschreibung zum Vorlesen');
        setSpeechStatusColor('error.main');
        return;
      }
      if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
      if (isSpeaking) return;

      const synthesis = window.speechSynthesis;
      if (synthesis.speaking) synthesis.cancel();

      // Clear any pending timeout
      if (speakTimeoutRef.current !== null) {
        clearTimeout(speakTimeoutRef.current);
        speakTimeoutRef.current = null;
      }

      // Preprocess and chunk the text with device-specific limits
      const processedText = preprocessText(rawText);
      const chunkSize = getChunkSize();
      const chunks = chunkText(processedText, chunkSize);
      chunksRef.current = chunks;
      currentChunkIndexRef.current = 0;
      intentionalStopRef.current = false;
      setIsSpeaking(true);
      setIsPaused(false);

      // Start speaking from the first chunk
      speakChunk(0);
    },
    [description, isSpeaking, speakChunk, speechAvailable],
  );

  const stopSpeaking = useCallback(() => {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;

    // Clear pending timeout to prevent race condition
    if (speakTimeoutRef.current !== null) {
      clearTimeout(speakTimeoutRef.current);
      speakTimeoutRef.current = null;
    }

    intentionalStopRef.current = true;
    if (window.speechSynthesis.speaking) {
      window.speechSynthesis.cancel();
    }
    setIsSpeaking(false);
    setIsPaused(true); // Mark as paused for resume/restart functionality
    // Keep chunks for resume - don't clear chunksRef
    setSpeechStatus('Pausiert');
    setSpeechStatusColor('text.secondary');
  }, []);

  const resumeSpeaking = useCallback(() => {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    if (!isPaused || chunksRef.current.length === 0) return;

    // Clear any pending timeout
    if (speakTimeoutRef.current !== null) {
      clearTimeout(speakTimeoutRef.current);
      speakTimeoutRef.current = null;
    }

    intentionalStopRef.current = false;
    setIsPaused(false);
    setIsSpeaking(true);

    // Resume from current chunk (replay from start to avoid missing content)
    const currentIndex = currentChunkIndexRef.current;
    if (currentIndex < chunksRef.current.length) {
      speakChunk(currentIndex);
    } else {
      // Invalid index, restart from beginning
      speakChunk(0);
    }
  }, [isPaused, speakChunk]);

  const restartSpeaking = useCallback(() => {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    if (!isPaused || chunksRef.current.length === 0) return;

    // Clear any pending timeout
    if (speakTimeoutRef.current !== null) {
      clearTimeout(speakTimeoutRef.current);
      speakTimeoutRef.current = null;
    }

    intentionalStopRef.current = false;
    setIsPaused(false);
    setIsSpeaking(true);
    currentChunkIndexRef.current = 0;

    // Start from the beginning
    speakChunk(0);
  }, [isPaused, speakChunk]);

  return {
    germanVoices,
    isPaused,
    isSpeaking,
    noVoices,
    speechAvailable,
    speechStatus,
    speechStatusColor,
    ttsDisabled,
    resumeSpeaking,
    restartSpeaking,
    speak,
    stopSpeaking,
  };
}
