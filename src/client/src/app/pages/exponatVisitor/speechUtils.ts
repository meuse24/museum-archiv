export function preprocessText(text: string): string {
  let processed = text;
  const abbreviations: Record<string, string> = {
    'z.B.': 'zum Beispiel',
    'u.a.': 'unter anderem',
    'usw.': 'und so weiter',
    'bzw.': 'beziehungsweise',
    'etc.': 'et cetera',
    'evtl.': 'eventuell',
    'ca.': 'circa',
    'Nr.': 'Nummer',
    'Dr.': 'Doktor',
    'Prof.': 'Professor',
    'str.': 'strasse',
    'Str.': 'Strasse',
  };

  Object.entries(abbreviations).forEach(([abbr, full]) => {
    const regex = new RegExp(abbr.replace('.', '\\.'), 'g');
    processed = processed.replace(regex, full);
  });

  processed = processed.replace(/\s+/g, ' ');
  processed = processed.replace(/\.\s/g, '. ');
  processed = processed.replace(/,\s/g, ', ');

  return processed.trim();
}

export function getChunkSize(): number {
  if (typeof window === 'undefined' || typeof navigator === 'undefined') return 500;
  const ua = navigator.userAgent;

  // iOS detection: includes iPadOS which reports as Macintosh
  if (/iPhone|iPad|iPod/i.test(ua)) return 200;

  // iPadOS detection: Safari on iPad reports as Macintosh but has touch support
  if (/Macintosh/i.test(ua) && navigator.maxTouchPoints > 1) return 200;

  // Android
  if (/Android/i.test(ua)) return 500;

  // Desktop
  return 1000;
}

export function chunkText(text: string, maxLength: number = 500): string[] {
  if (!text.trim()) return [];

  // Split by sentence endings, but also capture trailing text without punctuation
  const sentenceRegex = /[^.!?]+[.!?]+/g;
  const sentences: string[] = [];
  let match;
  let lastIndex = 0;

  while ((match = sentenceRegex.exec(text)) !== null) {
    sentences.push(match[0]);
    lastIndex = sentenceRegex.lastIndex;
  }

  // Capture any remaining text without sentence ending (FIX: Satzfragmente)
  if (lastIndex < text.length) {
    const remaining = text.slice(lastIndex).trim();
    if (remaining) {
      sentences.push(remaining);
    }
  }

  // If no sentences found, treat entire text as one sentence
  if (sentences.length === 0) {
    sentences.push(text);
  }

  const chunks: string[] = [];
  let currentChunk = '';

  for (const sentence of sentences) {
    const trimmedSentence = sentence.trim();
    if (!trimmedSentence) continue;

    // FIX: Hard 500-Zeichen-Limit - split long sentences at word boundaries
    if (trimmedSentence.length > maxLength) {
      // Save current chunk if it has content
      if (currentChunk.trim()) {
        chunks.push(currentChunk.trim());
        currentChunk = '';
      }

      // Split long sentence at word boundaries
      const words = trimmedSentence.split(/\s+/);
      let tempChunk = '';

      for (const word of words) {
        // If a single word is longer than maxLength, force-split it
        if (word.length > maxLength) {
          if (tempChunk.trim()) {
            chunks.push(tempChunk.trim());
            tempChunk = '';
          }
          // Split the word into maxLength pieces
          for (let i = 0; i < word.length; i += maxLength) {
            chunks.push(word.slice(i, i + maxLength));
          }
        } else if ((tempChunk + ' ' + word).length > maxLength) {
          if (tempChunk.trim()) {
            chunks.push(tempChunk.trim());
          }
          tempChunk = word;
        } else {
          tempChunk = tempChunk ? tempChunk + ' ' + word : word;
        }
      }

      if (tempChunk.trim()) {
        currentChunk = tempChunk;
      }
    } else if ((currentChunk + ' ' + trimmedSentence).length > maxLength && currentChunk) {
      // Adding this sentence would exceed limit, save current chunk
      chunks.push(currentChunk.trim());
      currentChunk = trimmedSentence;
    } else {
      // Add sentence to current chunk
      currentChunk = currentChunk ? currentChunk + ' ' + trimmedSentence : trimmedSentence;
    }
  }

  // Add the last chunk if there's content
  if (currentChunk.trim()) {
    chunks.push(currentChunk.trim());
  }

  return chunks.length > 0 ? chunks : [text.trim()];
}
