import { useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { FileText, ImageOff, Loader2 } from 'lucide-react';
import { api } from '@/lib/api';
import { cn } from '@/lib/utils';
import { useToast } from '@/components/ui/Toast';

/** Image served by a protected endpoint (fetched with the bearer token). */
export function ProtectedImage({ url, alt, className }: { url: string; alt: string; className?: string }) {
  const { data, isError, isLoading } = useQuery({
    queryKey: ['blob', url],
    queryFn: () => api.blobUrl(url),
    staleTime: 10 * 60_000,
    gcTime: 15 * 60_000,
    retry: false,
  });

  if (isLoading) return <div className={cn('flex items-center justify-center bg-surface-sunken', className)}><Loader2 className="h-5 w-5 animate-spin text-ink-faint" /></div>;
  if (isError || !data) return <div className={cn('flex items-center justify-center bg-surface-sunken', className)}><ImageOff className="h-5 w-5 text-ink-faint" /></div>;
  return <img src={data} alt={alt} className={cn('object-cover', className)} />;
}

/** Opens a protected file in a new tab. */
export function FileLink({ url, children, className }: { url: string; children: ReactNode; className?: string }) {
  const toast = useToast();
  const [loading, setLoading] = useState(false);

  const open = async () => {
    // Open the tab synchronously so popup blockers allow it, then point it at the blob.
    const tab = window.open('', '_blank');
    setLoading(true);
    try {
      const blobUrl = await api.blobUrl(url);
      if (tab) tab.location.href = blobUrl;
      else window.location.href = blobUrl;
    } catch (e) {
      tab?.close();
      toast.apiError(e, 'File could not be opened');
    } finally {
      setLoading(false);
    }
  };

  return (
    <button type="button" onClick={() => void open()} className={cn('inline-flex items-center gap-1.5 font-medium text-accent hover:underline', className)}>
      {loading ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <FileText className="h-3.5 w-3.5" />}
      {children}
    </button>
  );
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
