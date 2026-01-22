import { useEffect, useCallback } from 'react';

type KeyboardHandler = (event: KeyboardEvent) => void;
type KeyboardOptions = {
  ctrl?: boolean;
  shift?: boolean;
  alt?: boolean;
  preventDefault?: boolean;
  enabled?: boolean;
};

export function useKeyboard(
  key: string,
  handler: KeyboardHandler,
  options: KeyboardOptions = {}
) {
  const { ctrl = false, shift = false, alt = false, preventDefault = true, enabled = true } = options;

  const handleKeyDown = useCallback((event: KeyboardEvent) => {
    if (!enabled) return;

    const target = event.target as HTMLElement;
    const isInput = ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
    const isContentEditable = target.isContentEditable;

    // Buttons/Menus schützen (Space, Enter dort verhindern)
    const isButton = target.tagName === 'BUTTON' || target.role === 'button';
    const isMenu = target.role === 'menuitem' || target.closest('[role="menu"]');

    // Escape immer erlauben (schließt Dialoge)
    if (event.key === 'Escape') {
      // Keine Checks, direkt ausführen
    }
    // Modifier-Shortcuts (Ctrl/Cmd+S) in Inputs erlauben
    else if ((event.ctrlKey || event.metaKey) && isInput && key.toLowerCase() === 's') {
      // Ctrl+S auch in Inputs erlauben (Standard-Verhalten)
    }
    // Andere Shortcuts in Inputs blockieren
    else if (isInput || isContentEditable) {
      return;
    }
    // Space/Enter in Buttons/Menus blockieren (Native Bedienung)
    else if ((isButton || isMenu) && ['Space', 'Enter', ' '].includes(event.key)) {
      return;
    }

    // Modifier-Matching (Cmd ODER Ctrl für Cmd+S Support)
    const ctrlMatch = ctrl ? (event.ctrlKey || event.metaKey) : !event.ctrlKey && !event.metaKey;
    const shiftMatch = shift ? event.shiftKey : !event.shiftKey;
    const altMatch = alt ? event.altKey : !event.altKey;

    // Key-Match
    const keyMatch = event.key.toLowerCase() === key.toLowerCase() ||
                    event.code === key ||
                    (event.key === ' ' && key === 'Space');

    if (keyMatch && ctrlMatch && shiftMatch && altMatch) {
      if (preventDefault) event.preventDefault();
      handler(event);
    }
  }, [key, handler, ctrl, shift, alt, preventDefault, enabled]);

  useEffect(() => {
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [handleKeyDown]);
}
