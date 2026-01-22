// Must match the PHP ExponatCode secret to keep URLs compatible.
const SECRET = 'museum2024-secret-key-change-this';
const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

function checksum(id: number): string {
  return ALPHABET[(id * 7) % ALPHABET.length];
}

function base62Encode(num: number): string {
  if (num === 0) return '0';
  let result = '';
  let n = num;
  while (n > 0) {
    result = ALPHABET[n % ALPHABET.length] + result;
    n = Math.floor(n / ALPHABET.length);
  }
  return result;
}

function base62Decode(str: string): number | null {
  let result = 0;
  for (let i = 0; i < str.length; i += 1) {
    const char = str[i];
    const pos = ALPHABET.indexOf(char);
    if (pos === -1) return null;
    result = result * ALPHABET.length + pos;
  }
  return result;
}

function crc32(str: string): number {
  const crcTable: number[] = [];
  for (let n = 0; n < 256; n += 1) {
    let c = n;
    for (let k = 0; k < 8; k += 1) {
      c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
    }
    crcTable[n] = c;
  }

  let crc = 0 ^ -1;
  for (let i = 0; i < str.length; i += 1) {
    crc = (crc >>> 8) ^ crcTable[(crc ^ str.charCodeAt(i)) & 0xff];
  }
  return (crc ^ -1) >>> 0;
}

export function encodeExponatCode(id: number): string {
  const xorKey = crc32(SECRET) & 0xffff;
  const obfuscated = id ^ xorKey;
  return base62Encode(obfuscated) + checksum(id);
}

export function decodeExponatCode(code: string): number | null {
  if (!code || code.length < 2) return null;
  const checksumChar = code.slice(-1);
  const encoded = code.slice(0, -1);
  const obfuscated = base62Decode(encoded);
  if (obfuscated === null) return null;
  const xorKey = crc32(SECRET) & 0xffff;
  const id = obfuscated ^ xorKey;
  if (checksum(id) !== checksumChar) return null;
  return id;
}
