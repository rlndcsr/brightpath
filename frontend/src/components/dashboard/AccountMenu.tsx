"use client";

import { usePathname } from "next/navigation";
import { useEffect, useId, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { GuardedLink, useNavigation } from "@/components/navigation/NavigationBlocker";
import { initials } from "@/lib/initials";
import { SignOutButton } from "./SignOutButton";

/** True when focus or a click goes to a modal dialog (e.g. the unsaved-changes dialog the menu itself opened). */
const inDialog = (node: EventTarget | null) => node instanceof Element && node.closest("dialog") !== null;

const item =
  "flex min-h-11 w-full items-center rounded-lg px-3 text-left text-[15px] font-medium text-navy transition-colors duration-150 hover:bg-navy/[0.05] motion-reduce:transition-none";

/**
 * Initials avatar that discloses an account panel: the signed-in name and email (from the confirmed session),
 * Dashboard, My Profile, Account Settings (coming soon, inert), and Sign Out (the shared SignOutButton, so logout
 * behaviour is unchanged).
 * Disclosure pattern: the button has aria-expanded; Tab moves into the panel. Closes on Escape (focus returns
 * to the avatar), on a click or focus outside, and on navigation.
 * Feature 002: Dashboard and My Profile are GuardedLinks and Sign Out is guarded (FR-108). While the unsaved-changes
 * dialog is open the panel stays open, so Stay returns focus to the item and a failed Sign Out stays visible.
 */
export function AccountMenu() {
  const { user } = useAuth();
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const [path, setPath] = useState(pathname);
  const root = useRef<HTMLDivElement | null>(null);
  const button = useRef<HTMLButtonElement | null>(null);
  const panelId = useId();
  const { isDirty } = useNavigation();
  // As in Feature 001 a click closes the panel; with unsaved changes it stays open behind the dialog.
  const closeUnlessDirty = () => {
    if (!isDirty()) setOpen(false);
  };

  // Close when the route changes (adjusting state during render, not in an effect).
  if (path !== pathname) {
    setPath(pathname);
    setOpen(false);
  }

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (e: PointerEvent) => {
      if (!root.current?.contains(e.target as Node) && !inDialog(e.target)) setOpen(false);
    };
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape" && !inDialog(e.target)) {
        setOpen(false);
        button.current?.focus();
      }
    };
    document.addEventListener("pointerdown", onPointerDown);
    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown);
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [open]);

  if (!user) return null;
  const first = user.profile?.first_name ?? "";
  const last = user.profile?.last_name ?? "";
  const name = [first, last].filter(Boolean).join(" ");

  return (
    <div
      ref={root}
      className="relative"
      onBlur={(e) => {
        // Tabbing out of the avatar or panel closes it.
        if (open && !e.currentTarget.contains(e.relatedTarget as Node | null) && !inDialog(e.relatedTarget)) setOpen(false);
      }}
    >
      <button
        ref={button}
        type="button"
        aria-expanded={open}
        aria-controls={panelId}
        aria-label="Account menu"
        onClick={() => setOpen((v) => !v)}
        className="inline-flex size-10 items-center justify-center rounded-full bg-navy font-serif text-[15px] font-semibold text-white ring-2 ring-transparent ring-offset-2 ring-offset-white transition-shadow hover:ring-sky aria-expanded:ring-sky"
      >
        {initials(first, last) || "?"}
      </button>

      <div
        id={panelId}
        hidden={!open}
        className="absolute right-0 top-full z-40 mt-2 w-[min(18rem,calc(100vw-2rem))] rounded-xl border border-navy/10 bg-white p-1.5 shadow-[0_12px_32px_-8px_rgb(27_37_80/0.22),0_2px_6px_rgb(27_37_80/0.06)]"
      >
        <div className="mb-1.5 border-b border-navy/8 px-3 pb-3 pt-2">
          <p className="text-[15px] font-semibold leading-snug text-navy wrap-anywhere">{name}</p>
          <p className="mt-0.5 text-[13px] leading-snug text-ink break-all">{user.email}</p>
        </div>
        <GuardedLink href="/dashboard" onClick={closeUnlessDirty} className={item}>
          Dashboard
        </GuardedLink>
        <GuardedLink href="/dashboard/profile" onClick={closeUnlessDirty} className={item}>
          My Profile
        </GuardedLink>
        {/* Not available yet: focusable so it can be discovered, announced as unavailable, does nothing. */}
        <button type="button" aria-disabled="true" className={`${item} cursor-not-allowed justify-between gap-3 text-navy/70 hover:bg-transparent`}>
          Account Settings
          <span className="tag tag-muted min-h-6 px-2 text-[12px] font-semibold">
            <span className="sr-only">(</span>Coming soon<span className="sr-only">)</span>
          </span>
        </button>
        <SignOutButton
          className={`${item} aria-disabled:opacity-70`}
          wrapperClassName="w-full"
          statusClassName="mt-1 block"
        />
      </div>
    </div>
  );
}
