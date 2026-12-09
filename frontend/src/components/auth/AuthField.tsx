"use client";

import { useEffect, useId, useState } from "react";
import type { Notice } from "./useAuthForm";

// Form primitives shared by the Sign Up and Sign In forms.
//
// Inputs deliberately have no `name` attribute: even if a native form submission ever
// happened (before hydration, or with JavaScript off), no value would be included (FR-039).
// Browsers and password managers identify fields through `autoComplete`, `type` and `id`.
//
// `rounded-full!` is important-flagged because the global `:focus-visible` rule in globals.css
// is unlayered and would otherwise reset the radius to 4px on keyboard focus.
//
// Text inputs replace that global outline (which drew a second ring outside the border) with a
// single 2px border: the 1px border turns navy and a 1px inset shadow thickens it, so nothing
// shifts. `outline-transparent!` rather than `outline-none`: in forced-colours (high contrast)
// mode, shadows are dropped and the transparent outline is shown in the system colour instead.

type AuthFieldProps = {
  label: string;
  type: "text" | "email" | "password" | "tel";
  value: string;
  onChange: (value: string) => void;
  onBlur: (event: React.FocusEvent<HTMLElement>) => void;
  autoComplete: string;
  error?: string;
  hint?: React.ReactNode;
  placeholder?: string;
  maxLength?: number;
  /** Names the field in the visibility toggle, e.g. "password" or "password confirmation". */
  toggleName?: string;
  ref?: React.Ref<HTMLInputElement>;
};

export function AuthField({
  label,
  type,
  value,
  onChange,
  onBlur,
  autoComplete,
  error,
  hint,
  placeholder,
  maxLength,
  toggleName = "password",
  ref,
}: AuthFieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const errorId = `${id}-error`;
  const isPassword = type === "password";
  const [visible, setVisible] = useState(false);

  // Hide the password again if the page is restored from the back/forward cache (FR-018).
  useEffect(() => {
    if (!isPassword) return;
    const onPageShow = (e: PageTransitionEvent) => {
      if (e.persisted) setVisible(false);
    };
    window.addEventListener("pageshow", onPageShow);
    return () => window.removeEventListener("pageshow", onPageShow);
  }, [isPassword]);

  const describedBy = [hint ? hintId : null, error ? errorId : null].filter(Boolean).join(" ") || undefined;

  return (
    <div>
      <label htmlFor={id} className="block text-[14px] font-semibold text-navy">
        {label}
      </label>
      <div className="relative mt-2">
        <input
          ref={ref}
          id={id}
          type={isPassword && visible ? "text" : type}
          value={value}
          onChange={(e) => onChange(e.target.value)}
          onBlur={onBlur}
          autoComplete={autoComplete}
          placeholder={placeholder}
          maxLength={maxLength}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          spellCheck={type === "email" || type === "tel" || isPassword ? false : undefined}
          autoCapitalize={type === "email" || type === "tel" || isPassword ? "none" : "words"}
          className={`h-12 w-full rounded-full! border bg-white pl-5 text-[15px] text-navy caret-navy outline-transparent! transition-[border-color,box-shadow] duration-150 placeholder:text-ink/80 ${
            isPassword ? "pr-14" : "pr-5"
          } ${
            error
              ? "border-error focus:shadow-[inset_0_0_0_1px_var(--color-error)]"
              : "border-navy/55 hover:border-navy/80 focus:border-navy focus:shadow-[inset_0_0_0_1px_var(--color-navy)]"
          }`}
        />
        {isPassword && (
          <button
            type="button"
            onClick={() => setVisible((v) => !v)}
            aria-label={`${visible ? "Hide" : "Show"} ${toggleName}`}
            aria-controls={id}
            className="absolute right-1.5 top-1/2 inline-flex size-10 -translate-y-1/2 items-center justify-center rounded-full! text-ink transition-colors hover:bg-sky-pale hover:text-navy"
          >
            <EyeIcon off={visible} />
          </button>
        )}
      </div>
      {hint && (
        <p id={hintId} className="mt-2 text-[13px] leading-snug text-ink">
          {hint}
        </p>
      )}
      <FieldError id={errorId} message={error} />
    </div>
  );
}

type CheckboxProps = {
  checked: boolean;
  onChange: (checked: boolean) => void;
  children: React.ReactNode;
  error?: string;
  hint?: React.ReactNode;
  ref?: React.Ref<HTMLInputElement>;
};

export function Checkbox({ checked, onChange, children, error, hint, ref }: CheckboxProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const errorId = `${id}-error`;
  const describedBy = [hint ? hintId : null, error ? errorId : null].filter(Boolean).join(" ") || undefined;

  return (
    <div>
      <div className="flex items-start gap-3">
        <input
          ref={ref}
          id={id}
          type="checkbox"
          checked={checked}
          onChange={(e) => onChange(e.target.checked)}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          className="mt-px size-5 shrink-0 cursor-pointer accent-navy"
        />
        <label htmlFor={id} className="cursor-pointer text-[14px] leading-[1.45] text-navy">
          {children}
        </label>
      </div>
      {hint && (
        <p id={hintId} className="mt-1.5 pl-[30px] text-[13px] leading-snug text-ink">
          {hint}
        </p>
      )}
      <FieldError id={errorId} message={error} indent />
    </div>
  );
}

export function FieldError({ id, message, indent }: { id: string; message?: string; indent?: boolean }) {
  if (!message) return null;
  return (
    <p id={id} className={`mt-2 flex items-start gap-1.5 text-[13px] font-medium leading-snug text-error ${indent ? "pl-[30px]" : ""}`}>
      <svg className="mt-px shrink-0" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
        <circle cx="12" cy="12" r="9" />
        <path d="M12 7.5v5.5M12 16.5v.01" />
      </svg>
      <span>
        <span className="sr-only">Error: </span>
        {message}
      </span>
    </p>
  );
}

/** "or" separator between the Google option and the email form. */
export function Divider() {
  return (
    <div className="my-5 flex items-center gap-4 text-[13px] font-medium text-ink">
      <span aria-hidden="true" className="h-px flex-1 bg-navy/12" />
      or
      <span aria-hidden="true" className="h-px flex-1 bg-navy/12" />
    </div>
  );
}

/** Always-present live region; shows the notice only when it belongs to this location. */
export function NoticeRegion({ notice, source }: { notice: Notice | null; source: Notice["source"] }) {
  const message = notice?.source === source ? notice.message : null;
  return (
    <div role="status" className={message ? "mt-4" : undefined}>
      {message && (
        <p className="flex items-start gap-2.5 rounded-2xl bg-sky-pale/70 px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-sky/60">
          <svg className="mt-0.5 shrink-0" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5.5M12 7.5v.01" />
          </svg>
          <span>{message}</span>
        </p>
      )}
    </div>
  );
}

function EyeIcon({ off }: { off: boolean }) {
  return (
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
      <circle cx="12" cy="12" r="3" />
      {off && <path d="M4 4l16 16" />}
    </svg>
  );
}
