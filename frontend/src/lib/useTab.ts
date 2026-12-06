import { useSearchParams } from 'react-router';

/** Active tab kept in ?tab= so links (e.g. from notifications) can open a tab directly. */
export function useTab<T extends string>(tabs: readonly T[], fallback: T): [T, (t: T) => void] {
  const [params, setParams] = useSearchParams();
  const raw = params.get('tab') as T | null;
  const tab = raw && tabs.includes(raw) ? raw : fallback;
  const set = (t: T) =>
    setParams((prev) => {
      const next = new URLSearchParams(prev);
      if (t === fallback) next.delete('tab');
      else next.set('tab', t);
      return next;
    }, { replace: true });
  return [tab, set];
}
