import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { HelpToc } from '../app/pages/help/HelpToc';

describe('HelpToc', () => {
  it('renders toc links', () => {
    render(<HelpToc items={[{ id: 'start', label: 'Start' }, { id: 'login', label: 'Login' }]} />);

    expect(screen.getByText('Inhaltsverzeichnis')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Start' })).toHaveAttribute('href', '#start');
    expect(screen.getByRole('link', { name: 'Login' })).toHaveAttribute('href', '#login');
  });
});
