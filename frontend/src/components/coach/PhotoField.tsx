"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Icon } from "@/components/dashboard/icons";
import { ApiError, COACH_MESSAGES, coachApi, NetworkError, type PhotoRef } from "@/lib/api";
import { MESSAGES } from "./data";

/**
 * Professional photo in onboarding step 1 (contracts/ui-routes.md §6.2; FR-053 to FR-063; B-1).
 *
 * - Immediate client checks for type and size, then a local preview through an object URL.
 * - The file is uploaded to staging on selection, for the backend's authoritative validation. The account holds at
 *   most one staged photo: a new upload supersedes the previous unused one. Nothing is attached until a save sends
 *   the staged `photo_id`; the saved photo is unchanged until then.
 * - A 409 on upload means a newer upload (for example in another tab) superseded this one: the selection is cleared.
 * - Remove, and discarding the changes, retire the staged photo with `POST /photos/{id}/discard` (404 and 409 are
 *   ignored: it was already superseded or retired). Remove of a saved photo sends `photo_id: null` on the next save.
 * - Object URLs are revoked on replacement, cancel, unmount and account change (the page is keyed by account).
 * - Initials appear when there is no photo. A photo never implies identity verification (FR-062).
 */

/** The photo being edited: none, the draft's saved (attached) photo, or a staged upload with its local preview. */
export type PhotoValue = { kind: "none" } | { kind: "saved"; photo: PhotoRef } | { kind: "staged"; photo: PhotoRef; preview: string };

export type ObjectUrls = { create: (blob: Blob) => string; revoke: (url: string | null | undefined) => void };

/** Object URLs owned by a page: created here, revoked on request, and all revoked on unmount. */
export function useObjectUrls(): ObjectUrls {
  const urls = useRef(new Set<string>());
  useEffect(() => {
    const owned = urls.current;
    return () => {
      owned.forEach((url) => URL.revokeObjectURL(url));
      owned.clear();
    };
  }, []);
  const create = useCallback((blob: Blob) => {
    const url = URL.createObjectURL(blob);
    urls.current.add(url);
    return url;
  }, []);
  const revoke = useCallback((url: string | null | undefined) => {
    if (url && urls.current.delete(url)) URL.revokeObjectURL(url);
  }, []);
  return useMemo(() => ({ create, revoke }), [create, revoke]);
}

/** Loads a saved photo through the owner-only endpoint and shows it through an object URL; null while loading or on failure. */
export function useSavedPhotoUrl(id: string | null, urls: ObjectUrls): string | null {
  const [loaded, setLoaded] = useState<{ id: string; url: string | null } | null>(null);
  useEffect(() => {
    if (!id) return;
    let active = true;
    let created: string | null = null;
    coachApi.photo(id).then(
      (blob) => {
        if (!active) return;
        created = urls.create(blob);
        setLoaded({ id, url: created });
      },
      () => {
        // Missing or no longer available: the initials fallback is shown.
        if (active) setLoaded({ id, url: null });
      },
    );
    return () => {
      active = false;
      urls.revoke(created);
    };
  }, [id, urls]);
  return loaded && loaded.id === id ? loaded.url : null;
}

/** Retires a staged upload. Best effort: 404 and 409 mean it was already superseded or retired (contracts §5.3). */
export function discardStagedPhoto(id: string) {
  coachApi.discardPhoto(id).catch(() => undefined);
}

const TYPES = ["image/jpeg", "image/png", "image/webp"];
const MAX_BYTES = 2_097_152;

type Props = {
  value: PhotoValue;
  /** The draft's attached photo, restored when a selection is cleared. */
  saved: PhotoRef | null;
  /** Display URL of the saved photo, when loaded. */
  savedUrl: string | null;
  urls: ObjectUrls;
  onChange: (next: PhotoValue) => void;
  error?: string;
  onError: (message: string | null) => void;
  onBusyChange: (busy: boolean) => void;
  /** 401 or 403: the page re-checks the session and the Coach state. */
  onAccessProblem: (error: ApiError) => void;
  initials: string;
};

export function PhotoField({ value, saved, savedUrl, urls, onChange, error, onError, onBusyChange, onAccessProblem, initials }: Props) {
  const [uploading, setUploading] = useState<string | null>(null);
  const [status, setStatus] = useState("");
  const sequence = useRef(0);
  const latest = useRef(value);
  useEffect(() => {
    latest.current = value;
  });

  const display = uploading ?? (value.kind === "staged" ? value.preview : value.kind === "saved" ? savedUrl : null);
  const restore: PhotoValue = saved ? { kind: "saved", photo: saved } : { kind: "none" };

  async function upload(file: File) {
    const problem =
      file.size === 0 ? MESSAGES.photoMissing : !TYPES.includes(file.type) ? MESSAGES.photoType : file.size > MAX_BYTES ? MESSAGES.photoSize : null;
    if (problem) {
      setStatus("");
      onError(problem);
      return;
    }
    onError(null);
    const id = ++sequence.current;
    const preview = urls.create(file);
    setUploading(preview);
    setStatus("Uploading photo…");
    onBusyChange(true);
    try {
      const { data } = await coachApi.uploadPhoto(file);
      if (id !== sequence.current) return urls.revoke(preview);
      const previous = latest.current;
      if (previous.kind === "staged") urls.revoke(previous.preview);
      onChange({ kind: "staged", photo: data.photo, preview });
      setStatus("New photo uploaded. Save or continue to keep it.");
    } catch (err) {
      urls.revoke(preview);
      if (id !== sequence.current) return;
      setStatus("");
      onError(uploadError(err));
      if (err instanceof ApiError && err.status === 409) {
        // Superseded by a newer upload: this selection and any earlier staged one are gone.
        const previous = latest.current;
        if (previous.kind === "staged") urls.revoke(previous.preview);
        onChange(restore);
      }
      if (err instanceof ApiError && (err.status === 401 || err.status === 403)) onAccessProblem(err);
    } finally {
      if (id === sequence.current) {
        setUploading(null);
        onBusyChange(false);
      }
    }
  }

  function remove() {
    sequence.current += 1;
    if (value.kind === "staged") {
      discardStagedPhoto(value.photo.id);
      urls.revoke(value.preview);
    }
    onError(null);
    setStatus(saved ? "Photo removed. Save or continue to keep this change." : "Photo removed.");
    onChange({ kind: "none" });
  }

  const describedBy = ["co-photo-hint", error ? "co-photo-error" : null].filter(Boolean).join(" ");

  return (
    <div>
      <p className="text-[14px] font-semibold text-navy" id="co-photo-label">
        Profile photo (optional)
      </p>
      <div className="mt-3 flex flex-wrap items-center gap-5">
        <span className="inline-flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[24px] font-semibold text-navy ring-1 ring-navy/10">
          {display ? (
            // A local object URL (preview or owner-only download); next/image adds nothing for an in-memory blob.
            // eslint-disable-next-line @next/next/no-img-element
            <img src={display} alt="Your selected profile photo" className="size-full object-cover" />
          ) : (
            <span aria-hidden="true">{initials || <Icon name="camera" />}</span>
          )}
        </span>
        <div className="flex flex-wrap items-center gap-2">
          <input
            id="co-photo"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            disabled={uploading !== null}
            aria-labelledby="co-photo-label co-photo-button"
            aria-describedby={describedBy}
            aria-invalid={error ? true : undefined}
            className="peer sr-only"
            onChange={(e) => {
              const file = e.target.files?.[0];
              e.target.value = "";
              if (file) void upload(file);
            }}
          />
          <label
            id="co-photo-button"
            htmlFor="co-photo"
            className={`btn btn-secondary ring-1 ring-navy/15 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-navy ${
              uploading ? "cursor-progress opacity-80" : "cursor-pointer"
            }`}
          >
            <Icon name="camera" size={18} />
            {uploading ? "Uploading…" : value.kind === "none" ? "Choose photo" : "Change photo"}
          </label>
          {value.kind !== "none" && !uploading && (
            <button type="button" onClick={remove} className="btn px-4 text-navy underline-offset-4 hover:underline">
              Remove<span className="sr-only"> photo</span>
            </button>
          )}
        </div>
      </div>
      <p id="co-photo-hint" className="mt-2 text-[13px] leading-snug text-ink">
        A clear, friendly photo of your face works best. JPEG, PNG or WebP, up to 2 MB.
      </p>
      <p role="status" className={status ? "mt-2 text-[13px] font-medium leading-snug text-navy" : "sr-only"}>
        {status}
      </p>
      {error && (
        <p id="co-photo-error" className="mt-2 flex items-start gap-1.5 text-[13px] font-medium leading-snug text-error">
          <span className="sr-only">Error: </span>
          {error}
        </p>
      )}
    </div>
  );
}

function uploadError(error: unknown): string {
  if (error instanceof NetworkError) return "We couldn't upload your photo. Check your connection and try again.";
  if (!(error instanceof ApiError)) return "We couldn't upload your photo. Please try again.";
  switch (error.status) {
    case 422:
      // The backend's validation message, verbatim (contracts §9).
      return error.body.errors?.photo?.[0] ?? error.body.message ?? MESSAGES.photoType;
    case 409:
      return COACH_MESSAGES.photoUnusable;
    case 413:
      return MESSAGES.photoSize;
    case 403:
    case 429:
      return error.body.message ?? "We couldn't upload your photo. Please try again.";
    default:
      return "We couldn't upload your photo. Please try again.";
  }
}
