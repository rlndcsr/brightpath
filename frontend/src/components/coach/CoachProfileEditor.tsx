"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "@/components/auth/outcomes";
import { Icon } from "@/components/dashboard/icons";
import { useUnsavedChanges } from "@/components/navigation/NavigationBlocker";
import { ConfirmDialog, Dialog } from "@/components/ui/Dialog";
import {
  ApiError,
  COACH_MESSAGES,
  coachApi,
  coachConflict,
  NetworkError,
  type CoachFieldKey,
  type CoachProfile,
  type CoachProfileUpdate,
} from "@/lib/api";
import { initials } from "@/lib/initials";
import { ERROR_ORDER, ExpertiseStep, ExperienceStep, ProfileStep } from "./CoachOnboarding";
import { useCoachStatus } from "./CoachStatusProvider";
import {
  errorTarget,
  fromFields,
  mapServerErrors,
  sameForm,
  sentLinkIndexes,
  stepOf,
  toFields,
  validateStep,
  type DraftForm,
  type ErrorKey,
  type FieldErrors,
} from "./data";
import { discardStagedPhoto, PhotoField, useObjectUrls, type PhotoValue } from "./PhotoField";

/**
 * Edit modal for the professional profile (contracts/ui-routes.md §6, §6.1, §6.2; FR-044 to FR-052, FR-108).
 *
 * - A native modal through `Dialog`: explicit Save and Cancel, a single submit, a submitting state.
 * - Success: `onSaved` closes it and the page announces "Profile saved." 422: input kept, field errors shown and the
 *   first one focused. 409 stale: input kept, "Load latest version". 409 photo: the photo selection is cleared.
 * - Dismissal (Escape, backdrop, Cancel, close button): closes at once when nothing is unsaved, otherwise a stacked
 *   confirmation with "Keep editing" focused first. An unexpected close (a repeated Escape) re-opens the dialog.
 * - Unsaved input registers with the NavigationBlocker (`useUnsavedChanges`); beforeunload follows from that.
 * - Edit permission revoked (developer-approved, ui-routes §6.1): only a 403 on Save, or a refreshed state without
 *   `edit_profile` (the page unmounts this component), ends the editing session without the confirmation. The input
 *   lives only in this component, so it is discarded with it. The staged photo is retired best effort.
 * - The photo is staged on selection and only attached by Save (`photo_id`); Remove sends `photo_id: null`.
 */

type Props = {
  profile: CoachProfile;
  /** Object URL of the saved photo, loaded by the page. */
  savedPhotoUrl: string | null;
  /** 200 on Save: the new profile and the backend's message. */
  onSaved: (data: CoachProfile, message: string) => void;
  /** The latest saved version was loaded in place of the unsaved input (after a stale 409). */
  onLatest: (data: CoachProfile) => void;
  /** Cancelled, discarded or nothing to save; an optional announcement. */
  onClose: (announce?: string) => void;
  /** 403 on Save: the editing session is over, without the unsaved-changes confirmation. */
  onRevoked: () => void;
};

type Busy = null | "save" | "load";
type Notice = { text: string; tone: "success" | "error" };
type Confirm = { open: boolean; key: number };

const OFFLINE = "We couldn't confirm whether your profile was saved. Your entries are still here; check your connection and try again.";
const FAILED = "Something went wrong, and your profile wasn't saved. Please try again.";

const sectionHeading = "font-serif text-[22px] font-medium leading-[1.2] tracking-[-0.015em] text-navy";

export function CoachProfileEditor({ profile, savedPhotoUrl, onSaved, onLatest, onClose, onRevoked }: Props) {
  const auth = useAuth();
  const coachStatus = useCoachStatus();
  const urls = useObjectUrls();

  const [base, setBase] = useState(profile);
  const saved = useMemo(() => fromFields(base.profile), [base]);
  const savedPhoto = base.profile.photo;
  const [values, setValues] = useState<DraftForm>(saved);
  const [photo, setPhoto] = useState<PhotoValue>(savedPhoto ? { kind: "saved", photo: savedPhoto } : { kind: "none" });
  const [photoBusy, setPhotoBusy] = useState(false);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [summary, setSummary] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState<Busy>(null);
  const [confirm, setConfirm] = useState<Confirm>({ open: false, key: 0 });

  const busyRef = useRef<Busy>(null);
  const stagedId = useRef<string | null>(null);
  const titleRef = useRef<HTMLHeadingElement>(null);
  const pendingFocus = useRef<string | null>(null);

  const photoChanged = photo.kind === "staged" || (photo.kind === "none" && savedPhoto !== null);
  const dirty = photoChanged || !sameForm(values, saved);

  useUnsavedChanges(dirty, { save: () => submit(), discard: finishDiscard });

  useEffect(() => {
    stagedId.current = photo.kind === "staged" ? photo.photo.id : null;
  });

  // Whatever ends this editing session (including the page removing it after a revoked permission), a still-staged
  // photo is retired best effort; a 403, 404 or 409 answer is ignored (contracts §5.3).
  useEffect(() => {
    const staged = stagedId;
    return () => {
      if (staged.current) discardStagedPhoto(staged.current);
    };
  }, []);

  // After failed validation, focus goes to the first error.
  useEffect(() => {
    if (!pendingFocus.current) return;
    const target = document.getElementById(pendingFocus.current);
    pendingFocus.current = null;
    target?.focus();
  });

  function setBusyState(next: Busy) {
    busyRef.current = next;
    setBusy(next);
  }

  function releasePhoto() {
    if (photo.kind === "staged") {
      discardStagedPhoto(photo.photo.id);
      urls.revoke(photo.preview);
      stagedId.current = null;
    }
  }

  /** Closes the editor and drops the unsaved input and any staged photo. The saved profile is untouched. */
  function finishDiscard() {
    releasePhoto();
    setConfirm({ open: false, key: confirm.key });
    onClose();
  }

  /** Escape, backdrop click, Cancel or the close button (ui-routes §6.1). */
  function requestDismiss() {
    if (busyRef.current === "save") return;
    if (!dirty) return finishDiscard();
    // A new key stacks the confirmation above the editor again if the editor was just re-opened over it.
    setConfirm((c) => ({ open: true, key: c.open ? c.key + 1 : c.key }));
  }

  function update(patch: Partial<DraftForm>) {
    setValues((v) => ({ ...v, ...patch }));
    setNotice((n) => (n?.tone === "success" ? null : n));
    setErrors((prev) => {
      const next = { ...prev };
      for (const key of Object.keys(patch)) {
        if (key === "links") for (const k of Object.keys(next)) if (k === "links" || k.startsWith("link")) delete next[k as ErrorKey];
        delete next[key as ErrorKey];
      }
      return next;
    });
  }

  function setFieldError(key: ErrorKey, message: string | null) {
    setErrors((prev) => {
      const next = { ...prev };
      if (message) next[key] = message;
      else delete next[key];
      return next;
    });
  }

  function showErrors(found: FieldErrors) {
    const keys = [...ERROR_ORDER.filter((k) => found[k]), ...(Object.keys(found) as ErrorKey[]).filter((k) => !ERROR_ORDER.includes(k))];
    if (keys.length === 0) return;
    const first = keys.reduce((a, b) => (stepOf(b) < stepOf(a) ? b : a), keys[0]);
    pendingFocus.current = errorTarget(first);
    setErrors(found);
    setSummary(true);
  }

  /** Session or account check after a 401 or 403 (contracts §0.4). False when the Feature 001 handling takes over. */
  async function stillAllowed(): Promise<boolean> {
    const status = await auth.refresh();
    if (status !== "authenticated") return false;
    void coachStatus.refresh();
    return true;
  }

  async function handleFailure(error: unknown, linkIndexes: number[]) {
    if (error instanceof NetworkError) return setNotice({ text: OFFLINE, tone: "error" });
    if (!(error instanceof ApiError)) return setNotice({ text: FAILED, tone: "error" });
    switch (error.status) {
      case 422: {
        const { fields, other } = mapServerErrors(error.body.errors, linkIndexes);
        const hasFields = Object.keys(fields).length > 0;
        if (hasFields) showErrors(fields);
        if (other.length > 0 || !hasFields) {
          setNotice({ text: other.join(" ") || error.body.message || "Some details couldn't be saved. Please check them and try again.", tone: "error" });
        }
        return;
      }
      case 409: {
        void coachStatus.refresh();
        const kind = coachConflict(error);
        if (kind === "stale") return setConflict(true);
        if (kind === "photo") {
          // The staged photo is no longer usable: clear the selection, keep every other entry.
          if (photo.kind === "staged") urls.revoke(photo.preview);
          setPhoto(savedPhoto ? { kind: "saved", photo: savedPhoto } : { kind: "none" });
          return showErrors({ photo: COACH_MESSAGES.photoUnusable });
        }
        return setNotice({ text: error.body.message ?? FAILED, tone: "error" });
      }
      case 403:
        // Contracts §0.4: check the session first. If the account is still active, the editing session is over.
        if (await stillAllowed()) onRevoked();
        return;
      case 401:
        await stillAllowed();
        return;
      case 404:
        void coachStatus.refresh();
        return setNotice({ text: "We couldn't find your Coach profile, so your changes weren't saved.", tone: "error" });
      case 419:
        return setNotice({ text: SESSION_EXPIRED_MESSAGE, tone: "error" });
      case 429:
        return setNotice({ text: error.body.message ?? tooManyAttemptsMessage(error), tone: "error" });
      default:
        return setNotice({ text: FAILED, tone: "error" });
    }
  }

  /** Save. True only after the backend confirmed it. */
  async function submit(): Promise<boolean> {
    if (busyRef.current) return false;
    if (photoBusy) {
      setNotice({ text: "Wait for your photo to finish uploading, then try again.", tone: "error" });
      return false;
    }
    if (!dirty) {
      onClose("No changes to save.");
      return true;
    }
    // Client feedback only: the backend applies the strict rules to the merged result (FR-046).
    const found: FieldErrors = { ...validateStep(1, values, true), ...validateStep(2, values, true), ...validateStep(3, values, true) };
    if (Object.keys(found).length > 0) {
      showErrors(found);
      return false;
    }
    if (base.revision === undefined) {
      setNotice({ text: "Reload the page and try again.", tone: "error" });
      return false;
    }

    // Only the changed fields are sent; whitespace-only text is sent as null (cleared).
    const now = toFields(values);
    const was = toFields(saved);
    const fields: Partial<Record<CoachFieldKey, unknown>> = {};
    for (const key of Object.keys(now) as CoachFieldKey[]) {
      if (JSON.stringify(now[key]) !== JSON.stringify(was[key])) fields[key] = now[key];
    }
    const body: CoachProfileUpdate = { revision: base.revision };
    if (Object.keys(fields).length > 0) body.fields = fields as CoachProfileUpdate["fields"];
    if (photo.kind === "staged") body.photo_id = photo.photo.id;
    else if (photo.kind === "none" && savedPhoto) body.photo_id = null;

    setBusyState("save");
    setNotice(null);
    setConflict(false);
    try {
      const { message, data } = await coachApi.updateProfile(body);
      // The backend attached (or retired) the staged photo; nothing is left to discard.
      stagedId.current = null;
      onSaved(data, message || "Profile saved.");
      return true;
    } catch (error) {
      await handleFailure(error, sentLinkIndexes(values));
      return false;
    } finally {
      setBusyState(null);
    }
  }

  /** After a stale 409: the latest saved version replaces the unsaved input (FR-035). */
  async function loadLatest() {
    if (busyRef.current) return;
    setBusyState("load");
    try {
      const { data } = await coachApi.getProfile();
      if (data.read_only || data.revision === undefined) return onRevoked();
      releasePhoto();
      setBase(data);
      setValues(fromFields(data.profile));
      setPhoto(data.profile.photo ? { kind: "saved", photo: data.profile.photo } : { kind: "none" });
      setErrors({});
      setSummary(false);
      setConflict(false);
      setNotice({ text: "The latest saved version of your profile is loaded.", tone: "success" });
      onLatest(data);
    } catch (error) {
      if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
        if (!(await stillAllowed())) return;
        if (error.status === 403) return onRevoked();
      }
      setNotice({ text: "We couldn't load the latest version. Check your connection and try again.", tone: "error" });
    } finally {
      setBusyState(null);
    }
  }

  const firstName = base.account_name.first_name;
  const lastName = base.account_name.last_name;
  const remaining = (Object.keys(errors) as ErrorKey[]).filter((k) => errors[k]);
  const summaryText =
    summary && remaining.length > 0 ? `${remaining.length === 1 ? "One item needs" : `${remaining.length} items need`} attention before you save.` : "";
  const saving = busy === "save";
  const working = busy !== null;

  return (
    <>
      <Dialog
        open
        size="wide"
        onDismiss={requestDismiss}
        dismissible={!saving}
        reopenOnClose={dirty}
        titleId="profile-editor-title"
        descriptionId="profile-editor-desc"
        initialFocus={titleRef}
      >
        <div className="flex items-start justify-between gap-4">
          <div className="min-w-0">
            <h2
              id="profile-editor-title"
              ref={titleRef}
              tabIndex={-1}
              className="font-serif text-[26px] font-medium leading-[1.15] tracking-[-0.02em] text-navy outline-none sm:text-[30px]"
            >
              Edit your Coach profile
            </h2>
            <p id="profile-editor-desc" className="mt-1.5 text-[14px] leading-[1.55] text-ink">
              Your changes are saved only when you choose Save changes.
            </p>
          </div>
          <button
            type="button"
            onClick={() => requestDismiss()}
            aria-disabled={saving || undefined}
            className="inline-flex size-11 shrink-0 items-center justify-center rounded-full! text-ink hover:bg-navy/5 hover:text-navy"
          >
            <Icon name="close" size={20} />
            <span className="sr-only">Close editor</span>
          </button>
        </div>

        <form
          noValidate
          aria-labelledby="profile-editor-title"
          aria-busy={working || undefined}
          onSubmit={(e) => {
            e.preventDefault();
            void submit();
          }}
          className="mt-6"
        >
          <div role="status" className={summaryText || conflict || notice ? "mb-6 grid gap-3" : undefined}>
            {summaryText && (
              <div className="rounded-2xl bg-sky-pale/70 px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-sky/60">
                <p className="flex items-start gap-2.5 font-medium">
                  <Icon name="info" size={18} className="mt-px shrink-0" />
                  {summaryText}
                </p>
                <ul className="mt-2 grid list-disc gap-1 pl-10">
                  {remaining.map((k) => (
                    <li key={k}>{errors[k]}</li>
                  ))}
                </ul>
              </div>
            )}
            {conflict && (
              <div className="rounded-2xl bg-white px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-error/40">
                <p className="font-semibold text-error">Your profile was changed elsewhere.</p>
                <p className="mt-1">Your entries are still here. Loading the latest version replaces the changes you haven&apos;t saved.</p>
                <button
                  type="button"
                  onClick={() => void loadLatest()}
                  aria-disabled={working || undefined}
                  className="btn btn-secondary mt-3 ring-1 ring-navy/15 aria-disabled:cursor-progress"
                >
                  {busy === "load" ? "Loading…" : "Load latest version"}
                </button>
              </div>
            )}
            {notice && (
              <p
                className={`flex items-start gap-2.5 rounded-2xl px-4 py-3 text-[14px] font-medium leading-snug text-navy ring-1 ${
                  notice.tone === "success" ? "bg-mint/15 ring-mint/50" : "bg-white ring-error/40"
                }`}
              >
                <Icon name={notice.tone === "success" ? "check" : "info"} size={18} className="mt-px shrink-0" />
                {notice.text}
              </p>
            )}
          </div>

          <div className="grid gap-10">
            <section aria-labelledby="edit-profile-heading" className="grid gap-5">
              <h3 id="edit-profile-heading" className={sectionHeading}>
                Professional profile
              </h3>
              <ProfileStep values={values} errors={errors} update={update} firstName={firstName} lastName={lastName}>
                <PhotoField
                  value={photo}
                  saved={savedPhoto}
                  savedUrl={savedPhotoUrl}
                  urls={urls}
                  onChange={(next) => {
                    setPhoto(next);
                    setNotice((n) => (n?.tone === "success" ? null : n));
                  }}
                  error={errors.photo}
                  onError={(message) => setFieldError("photo", message)}
                  onBusyChange={setPhotoBusy}
                  onAccessProblem={() => void stillAllowed()}
                  initials={initials(firstName, lastName)}
                />
              </ProfileStep>
            </section>
            <section aria-labelledby="edit-expertise-heading" className="grid gap-5 border-t border-navy/8 pt-8">
              <h3 id="edit-expertise-heading" className={sectionHeading}>
                Expertise and skills
              </h3>
              <ExpertiseStep values={values} errors={errors} update={update} setFieldError={setFieldError} />
            </section>
            <section aria-labelledby="edit-experience-heading" className="grid gap-5 border-t border-navy/8 pt-8">
              <h3 id="edit-experience-heading" className={sectionHeading}>
                Experience and qualifications
              </h3>
              <ExperienceStep values={values} errors={errors} update={update} />
            </section>
          </div>

          <div className="sticky bottom-0 -mx-6 -mb-6 mt-8 flex flex-col-reverse gap-3 border-t border-navy/8 bg-white px-6 py-4 sm:-mx-8 sm:-mb-8 sm:flex-row sm:justify-end sm:px-8">
            <button
              type="button"
              onClick={() => requestDismiss()}
              aria-disabled={saving || undefined}
              className="btn btn-secondary ring-1 ring-navy/15 aria-disabled:cursor-progress aria-disabled:opacity-80"
            >
              Cancel
            </button>
            <button type="submit" aria-disabled={working || undefined} className="btn btn-primary aria-disabled:cursor-progress aria-disabled:opacity-80">
              {saving ? "Saving…" : "Save changes"}
            </button>
          </div>
        </form>
      </Dialog>

      <ConfirmDialog
        key={confirm.key}
        open={confirm.open}
        title="Discard your changes?"
        description={
          <p>
            Your unsaved changes, and any photo you chose, will be discarded. What you saved before stays as it is.
          </p>
        }
        cancelLabel="Keep editing"
        confirmLabel="Discard changes"
        destructive
        onCancel={() => setConfirm((c) => ({ ...c, open: false }))}
        onConfirm={finishDiscard}
      />
    </>
  );
}
