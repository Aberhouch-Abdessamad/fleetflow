import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router';
import type { ListParams } from '@/types/api';

/**
 * List state (page, search, sort, filters) kept in the URL so lists are
 * shareable and survive reloads.
 */
export function useListState(defaults: { sort?: string; filters?: string[] } = {}) {
  const [params, setParams] = useSearchParams();
  const filterKeys = defaults.filters ?? [];

  const state = useMemo(() => {
    const list: ListParams = {
      page: Number(params.get('page') ?? 1) || 1,
      search: params.get('search') ?? '',
      sort: params.get('sort') ?? defaults.sort ?? '',
    };
    for (const key of filterKeys) list[key] = params.get(key) ?? '';
    return list;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params, defaults.sort, filterKeys.join(',')]);

  const update = useCallback(
    (patch: Partial<Record<string, string | number>>, resetPage = true) => {
      setParams(
        (prev) => {
          const next = new URLSearchParams(prev);
          for (const [k, v] of Object.entries(patch)) {
            if (v === '' || v === undefined || v === null) next.delete(k);
            else next.set(k, String(v));
          }
          if (resetPage && !('page' in patch)) next.delete('page');
          return next;
        },
        { replace: true },
      );
    },
    [setParams],
  );

  return {
    params: state,
    setPage: (page: number) => update({ page }, false),
    setSearch: (search: string) => update({ search }),
    setSort: (sort: string) => update({ sort }),
    setFilter: (key: string, value: string) => update({ [key]: value }),
    setFilters: (patch: Record<string, string>) => update(patch),
  };
}
