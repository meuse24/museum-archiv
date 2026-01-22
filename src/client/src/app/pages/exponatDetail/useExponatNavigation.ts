import { useState } from 'react';
import type { NavigateFunction } from 'react-router-dom';

import { listExponate } from '../../api/exponate';

export type ExponatNavState = {
  ids: number[];
  index: number;
  query: string;
  page: number;
  pageSize: number;
  totalPages: number;
  totalItems: number;
};

type UseExponatNavigationArgs = {
  navState: ExponatNavState | null;
  disabled: boolean;
  hasUnsavedChanges: boolean;
  navigate: NavigateFunction;
};

export function useExponatNavigation({ navState, disabled, hasUnsavedChanges, navigate }: UseExponatNavigationArgs) {
  const [navBusy, setNavBusy] = useState(false);
  const [navError, setNavError] = useState<string | null>(null);

  const navActive = Boolean(navState && (navState.totalItems > 1 || navState.totalPages > 1 || navState.ids.length > 1));
  const navPageSize = navState?.pageSize && navState.pageSize > 0 ? navState.pageSize : navState?.ids.length ?? 1;
  const navPosition = navState ? (navState.page - 1) * navPageSize + navState.index + 1 : 0;
  const navTotalItems = navState ? navState.totalItems || navState.ids.length : 0;
  const canPrev = navState ? navState.index > 0 || navState.page > 1 : false;
  const canNext = navState ? navState.index < navState.ids.length - 1 || navState.page < navState.totalPages : false;
  const navDisabled = navBusy || disabled;
  const backToResultsUrl = navState ? (navState.query ? `/exponate?${navState.query}` : '/exponate') : null;

  const confirmDiscardChanges = () => {
    if (!hasUnsavedChanges) return true;
    return window.confirm('Es gibt ungespeicherte Aenderungen. Trotzdem wechseln?');
  };

  const buildPageQuery = (baseQuery: string, page: number, pageSize: number) => {
    const params = new URLSearchParams(baseQuery);
    params.set('page', String(page));
    if (!params.get('pageSize') && pageSize) {
      params.set('pageSize', String(pageSize));
    }
    return params.toString();
  };

  const handleNavigate = async (direction: 'prev' | 'next') => {
    if (!navState || navDisabled) return;
    if (!confirmDiscardChanges()) return;
    setNavError(null);

    const nextIndex = navState.index + (direction === 'prev' ? -1 : 1);
    if (nextIndex >= 0 && nextIndex < navState.ids.length) {
      const targetId = navState.ids[nextIndex];
      navigate(`/exponate/${targetId}`, { state: { nav: { ...navState, index: nextIndex } } });
      return;
    }

    const targetPage = navState.page + (direction === 'prev' ? -1 : 1);
    if (targetPage < 1 || targetPage > navState.totalPages) return;

    setNavBusy(true);
    try {
      const pageQuery = buildPageQuery(navState.query, targetPage, navPageSize);
      const response = await listExponate(pageQuery);
      const pageItems = Array.isArray(response) ? response : response.items;
      if (!pageItems || pageItems.length === 0) {
        setNavError('Keine weiteren Treffer gefunden.');
        return;
      }
      const ids = pageItems.map((item) => item.id);
      const index = direction === 'prev' ? ids.length - 1 : 0;
      const nextNav: ExponatNavState = {
        ...navState,
        ids,
        index,
        page: Array.isArray(response) ? targetPage : Number(response.currentPage ?? targetPage),
        pageSize: Array.isArray(response) ? navPageSize : Number(response.pageSize ?? navPageSize),
        totalPages: Array.isArray(response) ? navState.totalPages : Number(response.totalPages ?? navState.totalPages),
        totalItems: Array.isArray(response) ? navState.totalItems : Number(response.totalItems ?? navState.totalItems),
        query: pageQuery,
      };
      navigate(`/exponate/${ids[index]}`, { state: { nav: nextNav } });
    } catch (err) {
      setNavError(err instanceof Error ? err.message : 'Navigation fehlgeschlagen.');
    } finally {
      setNavBusy(false);
    }
  };

  return {
    navActive,
    navError,
    navDisabled,
    navPosition,
    navTotalItems,
    canPrev,
    canNext,
    backToResultsUrl,
    handleNavigate,
  };
}
