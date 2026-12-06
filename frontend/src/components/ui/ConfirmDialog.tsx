import { useState, type ReactNode } from 'react';
import { Button } from './Button';
import { Textarea } from './Form';
import { Modal } from './Modal';

interface ConfirmDialogProps {
  open: boolean;
  onClose: () => void;
  onConfirm: (reason: string) => void | Promise<unknown>;
  title: ReactNode;
  description: ReactNode;
  confirmLabel: string;
  tone?: 'danger' | 'primary';
  loading?: boolean;
  /** When set, the user must enter a reason (min length) before confirming. */
  reason?: { label: string; minLength: number; placeholder?: string };
  error?: string | undefined;
}

export function ConfirmDialog({
  open,
  onClose,
  onConfirm,
  title,
  description,
  confirmLabel,
  tone = 'primary',
  loading = false,
  reason,
  error,
}: ConfirmDialogProps) {
  const [text, setText] = useState('');
  const tooShort = reason !== undefined && text.trim().length < reason.minLength;

  const close = () => {
    setText('');
    onClose();
  };

  return (
    <Modal
      open={open}
      onClose={close}
      locked={loading}
      size="sm"
      title={title}
      footer={
        <>
          <Button variant="secondary" onClick={close} disabled={loading}>
            Cancel
          </Button>
          <Button
            variant={tone === 'danger' ? 'danger' : 'primary'}
            loading={loading}
            disabled={tooShort}
            onClick={() => void onConfirm(text.trim())}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        <div className="text-sm text-ink-muted">{description}</div>
        {reason && (
          <Textarea
            label={reason.label}
            required={reason.minLength > 0}
            value={text}
            placeholder={reason.placeholder}
            onChange={(e) => setText(e.target.value)}
            hint={reason.minLength > 0 ? `At least ${reason.minLength} characters. This is recorded in the audit log.` : 'Optional. Recorded in the audit log.'}
            error={error}
            maxLength={2000}
          />
        )}
        {!reason && error && (
          <p role="alert" className="text-sm font-medium text-danger">
            {error}
          </p>
        )}
      </div>
    </Modal>
  );
}
