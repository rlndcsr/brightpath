"use client";

import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "@/components/auth/outcomes";
import { AREAS } from "@/components/dashboard/HomeView";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { GuardedLink, useNavigation, useUnsavedChanges } from "@/components/navigation/NavigationBlocker";
import { ConfirmDialog } from "@/components/ui/Dialog";
import {
  ApiError,
  COACH_MESSAGES,
  coachApi,
  coachConflict,
  NetworkError,
  type AccountName,
  type CoachStatus,
  type DraftTokens,
  type DraftUpdate,
  type OnboardingDraftData,
  type PhotoRef,
} from "@/lib/api";
import { LANGUAGES, LEARNING_AREAS, languageLabel, learningAreaLabel, SUGGESTED_SKILLS } from "@/lib/coach/catalog";
import { skillKey } from "@/lib/coach/text";
import { initials } from "@/lib/initials";
import { EmailVerificationPrompt } from "@/components/verification/EmailVerificationPrompt";
import { CoachGate, CoachSkeleton } from "./CoachGate";
import { CoachPreviewCard } from "./CoachPreviewCard";
import { useCoachStatus } from "./CoachStatusProvider";
import {
  EMPTY_FORM,
  errorTarget,
  fromFields,
  inputCeiling,
  LIMITS,
  mapServerErrors,
  sameForm,
  sentLinkIndexes,
  skillError,
  stepOf,
  toFields,
  validateDraft,
  validateStep,
  type DraftForm,
  type ErrorKey,
  type FieldErrors,
} from "./data";
import { ChoiceGroup, Chip, TagInput, TextField } from "./fields";
import { discardStagedPhoto, PhotoField, useObjectUrls, useSavedPhotoUrl, type PhotoValue } from "./PhotoField";

/**
 * Coach onboarding (Feature 002, US1 and US2; contracts/ui-routes.md §4; FR-026 to FR-042, FR-100, FR-108).
 *
 * - The draft lives on the backend. This page holds only the values being edited, in memory (never Web Storage).
 * - Introduction: "Get started" creates the draft. A draft resumes at the backend's `resume_step`.
 * - Continue saves with `advance: true` and moves on only after a 200; on 422 the user stays, with errors focused
 *   and announced. The wizard's Back keeps the values without a request. Save and exit says "saved" only after a 200.
 * - Unsaved changes are registered with the NavigationBlocker, so every application-controlled navigation asks first.
 * - 409 stale keeps the input and offers "Load latest version"; 404 (draft gone) re-reads the Coach state and follows
 *   CoachGate; other 403 and 409 responses re-read it too (contracts §0.4).
 * - Review shows every section with Edit, and Activate only when the backend says activation is available (FR-013).
 *
 * The prototype's fake completion, in-memory "completed" flag and unsaved welcome message are gone.
 */

const STEPS: { title: string; short: string; intro: string }[] = [
  { title: "Professional profile", short: "Profile", intro: "Introduce yourself the way you'd like learners to see you." },
  {
    title: "Expertise and skills",
    short: "Expertise",
    intro: "Choose the areas you'd like to coach in and the subjects and skills you can share.",
  },
  { title: "Experience and qualifications", short: "Experience", intro: "Optional details that help learners understand your background." },
  { title: "Review and preview", short: "Review", intro: "Check your details and see how your Coach profile could look to learners." },
];

/** Error keys in on-screen order, for focus and the summary. */
export const ERROR_ORDER: ErrorKey[] = [
  "photo",
  "headline",
  "introduction",
  "languages",
  "learningAreas",
  "skills",
  "experience",
  "education",
  "certifications",
  "links",
  "link0",
  "link1",
  "link2",
];

const ACTIVATION_UNAVAILABLE = "Coach activation isn't available yet. Your draft is saved and you can keep editing it.";

type Action = "start" | "save" | "activate" | "discard";

const OFFLINE: Record<Action, string> = {
  start: "We couldn't start your Coach setup. Check your connection and try again.",
  save: "We couldn't confirm whether your draft was saved. Your entries are still here; check your connection and try again.",
  activate: "We couldn't confirm whether your Coach profile was activated. Check your connection and try again.",
  discard: "We couldn't confirm whether your draft was discarded. Check your connection and try again.",
};

const FAILED: Record<Action, string> = {
  start: "Something went wrong, and your Coach setup wasn't started. Please try again.",
  save: "Something went wrong, and your draft wasn't saved. Please try again.",
  activate: "Something went wrong, and your Coach profile wasn't activated. Please try again.",
  discard: "Something went wrong, and your draft wasn't discarded. Please try again.",
};

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

/** `/coach/onboarding`: the gate admits `none` and `draft` only. Keyed by account, so nothing carries across accounts. */
export function CoachOnboardingPage() {
  const { user } = useAuth();
  return <CoachGate page="onboarding">{(coach) => <CoachOnboarding key={user?.id ?? "signed-out"} coach={coach} />}</CoachGate>;
}

type Phase = "loading" | "intro" | "steps" | "error";
type Busy = null | "start" | "continue" | "save" | "discard" | "activate" | "load";
type SummaryKind = "continue" | "save" | "activate";
type Notice = { text: string; tone: "success" | "error" };

const withError = (prev: FieldErrors, key: ErrorKey, message: string | null): FieldErrors => {
  const next = { ...prev };
  if (message) next[key] = message;
  else delete next[key];
  return next;
};

export function CoachOnboarding({ coach }: { coach: CoachStatus }) {
  const auth = useAuth();
  const coachStatus = useCoachStatus();
  const { forceNavigate } = useNavigation();
  const urls = useObjectUrls();

  const [phase, setPhase] = useState<Phase>(coach.state === "draft" ? "loading" : "intro");
  const [accountName, setAccountName] = useState<AccountName | null>(null);
  const [progress, setProgress] = useState<number | undefined>(undefined);
  const [savedPhoto, setSavedPhoto] = useState<PhotoRef | null>(null);
  const [saved, setSaved] = useState<DraftForm>(EMPTY_FORM);
  const [values, setValues] = useState<DraftForm>(EMPTY_FORM);
  const [photo, setPhoto] = useState<PhotoValue>({ kind: "none" });
  const [photoBusy, setPhotoBusy] = useState(false);
  const [step, setStep] = useState(1);
  const [reached, setReached] = useState(1);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [summary, setSummary] = useState<SummaryKind | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState<Busy>(null);
  const [discardOpen, setDiscardOpen] = useState(false);
  const [introNotice, setIntroNotice] = useState("");
  const [introError, setIntroError] = useState("");

  const draftTokens = useRef<DraftTokens | null>(null);
  const busyRef = useRef<Busy>(null);
  const sequence = useRef(0);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const navigated = useRef(false);
  const pendingFocus = useRef<string | null>(null);
  const resumeOnMount = useRef(coach.state === "draft");

  const savedUrl = useSavedPhotoUrl(savedPhoto?.id ?? null, urls);
  const photoUrl = photo.kind === "staged" ? photo.preview : photo.kind === "saved" ? savedUrl : null;
  const photoChanged = photo.kind === "staged" || (photo.kind === "none" && savedPhoto !== null);
  const dirty = phase === "steps" && (photoChanged || !sameForm(values, saved));
  const activationAvailable = coach.activation?.available === true;

  useUnsavedChanges(dirty, { save: () => submit("save"), discard: resetToSaved });

  // After moving between screens, focus goes to the new heading; after failed validation, to the first error.
  useEffect(() => {
    if (pendingFocus.current) {
      const target = document.getElementById(pendingFocus.current);
      pendingFocus.current = null;
      target?.focus();
    } else if (navigated.current) {
      navigated.current = false;
      headingRef.current?.focus();
    }
  });

  function setBusyState(next: Busy) {
    busyRef.current = next;
    setBusy(next);
  }

  // ---- draft state -------------------------------------------------------------------------------------------

  /** Takes a draft response. `sent` (after a save) keeps any input typed while the request was in flight. */
  function applyDraft(data: OnboardingDraftData, mode: "resume" | "latest" | "saved", sent?: DraftForm) {
    const d = data.draft;
    draftTokens.current = { draft_id: d.draft_id, revision: d.revision };
    setAccountName(data.account_name);
    setProgress(d.progress);
    setSavedPhoto(d.photo);
    const form = fromFields(d.fields);
    setSaved(form);
    if (mode === "saved" && sent) setValues((current) => (sameForm(current, sent) ? form : current));
    else setValues(form);
    if (photo.kind === "staged") {
      // After a save the staged photo is attached (or retired by the backend); otherwise it is discarded here.
      if (mode !== "saved") discardStagedPhoto(photo.photo.id);
      urls.revoke(photo.preview);
    }
    setPhoto(d.photo ? { kind: "saved", photo: d.photo } : { kind: "none" });
    if (mode === "resume") {
      setStep(d.resume_step);
      setReached(d.resume_step);
    } else if (mode === "latest") {
      setStep((s) => Math.min(s, d.resume_step));
      setReached(d.resume_step);
    }
    setErrors({});
    setSummary(null);
    setConflict(false);
    setPhase("steps");
  }

  /** Back to the last saved values: Leave without saving (FR-108) discards only the unsaved changes. */
  function resetToSaved() {
    if (photo.kind === "staged") {
      discardStagedPhoto(photo.photo.id);
      urls.revoke(photo.preview);
    }
    setValues(saved);
    setPhoto(savedPhoto ? { kind: "saved", photo: savedPhoto } : { kind: "none" });
    setErrors({});
    setSummary(null);
  }

  /** The introduction state (no draft), with an optional message. In-memory input is dropped, never saved. */
  function toIntro(message: string) {
    if (photo.kind === "staged") urls.revoke(photo.preview);
    draftTokens.current = null;
    setSaved(EMPTY_FORM);
    setValues(EMPTY_FORM);
    setPhoto({ kind: "none" });
    setSavedPhoto(null);
    setProgress(undefined);
    setErrors({});
    setSummary(null);
    setConflict(false);
    setNotice(null);
    setStep(1);
    setReached(1);
    setIntroNotice(message);
    navigated.current = true;
    setPhase("intro");
  }

  /** Session or account check after a 401 or 403 (contracts §0.4). False when the Feature 001 handling takes over. */
  async function stillAllowed(): Promise<boolean> {
    const status = await auth.refresh();
    if (status !== "authenticated") return false;
    void coachStatus.refresh();
    return true;
  }

  /** The draft was discarded or activated elsewhere (404): follow the backend-confirmed state (CoachGate). */
  async function draftGone(message: string) {
    const next = await coachStatus.refresh();
    if (!next || next.state === "none" || next.state === "draft") toIntro(message);
  }

  async function load(mode: "resume" | "latest") {
    const id = ++sequence.current;
    if (mode === "latest") setBusyState("load");
    try {
      const { data } = await coachApi.getDraft();
      if (id !== sequence.current) return;
      if (mode === "latest") navigated.current = true;
      applyDraft(data, mode);
      if (mode === "latest") setNotice({ text: "The latest saved version of your draft is loaded.", tone: "success" });
    } catch (error) {
      if (id !== sequence.current) return;
      if (error instanceof ApiError) {
        if (error.status === 404) return void draftGone("");
        if (error.status === 409) return void coachStatus.refresh();
        if ((error.status === 401 || error.status === 403) && !(await stillAllowed())) return;
      }
      if (mode === "resume") setPhase("error");
      else setNotice({ text: "We couldn't load the latest version. Check your connection and try again.", tone: "error" });
    } finally {
      if (mode === "latest") setBusyState(null);
    }
  }
  const loadRef = useRef(load);
  useEffect(() => {
    loadRef.current = load;
  });

  // A saved draft resumes once, on arrival (FR-032).
  useEffect(() => {
    if (resumeOnMount.current) void loadRef.current("resume");
  }, []);

  // ---- editing -----------------------------------------------------------------------------------------------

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
    setErrors((prev) => withError(prev, key, message));
  }

  /** Shows errors on the earliest step that has one, focuses its first field and summarizes them (ui-routes §8). */
  function showErrors(found: FieldErrors, kind: SummaryKind) {
    const keys = [...ERROR_ORDER.filter((k) => found[k]), ...(Object.keys(found) as ErrorKey[]).filter((k) => !ERROR_ORDER.includes(k))];
    if (keys.length === 0) return;
    const target = Math.min(...keys.map(stepOf));
    const first = keys.find((k) => stepOf(k) === target) ?? keys[0];
    pendingFocus.current = errorTarget(first);
    setStep(target);
    setErrors(found);
    setSummary(kind);
  }

  function goTo(target: number) {
    if (target === step || target < 1 || target > STEPS.length) return;
    // Forward only to steps already reached and only without unsaved changes: Review always shows saved values.
    if (target > step && (dirty || target > reached)) return;
    navigated.current = true;
    setErrors({});
    setSummary(null);
    setStep(target);
  }

  // ---- requests ----------------------------------------------------------------------------------------------

  async function handleFailure(error: unknown, linkIndexes: number[], action: Action, kind: SummaryKind = "save") {
    if (error instanceof NetworkError) {
      if (action === "activate") void coachStatus.refresh();
      setNotice({ text: OFFLINE[action], tone: "error" });
      return;
    }
    if (!(error instanceof ApiError)) {
      setNotice({ text: FAILED[action], tone: "error" });
      return;
    }
    switch (error.status) {
      case 422: {
        const { fields, other } = mapServerErrors(error.body.errors, linkIndexes);
        const hasFields = Object.keys(fields).length > 0;
        if (hasFields) showErrors(fields, action === "activate" ? "activate" : kind);
        if (other.length > 0 || !hasFields) {
          setNotice({ text: other.join(" ") || error.body.message || "Some details couldn't be saved. Please check them and try again.", tone: "error" });
        }
        return;
      }
      case 409: {
        void coachStatus.refresh();
        const kind = coachConflict(error);
        if (kind === "stale") return setConflict(true);
        if (kind === "profile_exists") return; // CoachGate takes the Coach to the Dashboard.
        if (kind === "photo") {
          if (photo.kind === "staged") urls.revoke(photo.preview);
          setPhoto(savedPhoto ? { kind: "saved", photo: savedPhoto } : { kind: "none" });
          return showErrors({ photo: COACH_MESSAGES.photoUnusable }, "save");
        }
        setNotice({ text: error.body.message ?? FAILED[action], tone: "error" });
        return;
      }
      case 404:
        return void draftGone(
          action === "discard" ? "This draft was already discarded." : "This draft was discarded in another tab or device, so your changes weren't saved.",
        );
      case 401:
      case 403:
        if (!(await stillAllowed())) return;
        setNotice({ text: error.status === 403 ? (error.body.message ?? COACH_MESSAGES.capabilityDenied) : FAILED[action], tone: "error" });
        return;
      case 419:
        setNotice({ text: SESSION_EXPIRED_MESSAGE, tone: "error" });
        return;
      case 429:
        setNotice({ text: error.body.message ?? tooManyAttemptsMessage(error), tone: "error" });
        return;
      default:
        setNotice({ text: FAILED[action], tone: "error" });
    }
  }

  async function start() {
    if (busyRef.current) return;
    setBusyState("start");
    setIntroError("");
    setIntroNotice("");
    try {
      const { data } = await coachApi.startDraft();
      navigated.current = true;
      applyDraft(data, "resume");
      void coachStatus.refresh();
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        void coachStatus.refresh();
        // A draft already exists (another tab or device): resume it. A profile: CoachGate redirects.
        if (coachConflict(error) === "draft_exists") {
          navigated.current = true;
          await load("resume");
        }
        return;
      }
      if (error instanceof ApiError && (error.status === 401 || error.status === 403) && !(await stillAllowed())) return;
      if (error instanceof NetworkError) setIntroError(OFFLINE.start);
      else if (error instanceof ApiError && (error.status === 403 || error.status === 429)) setIntroError(error.body.message ?? FAILED.start);
      else if (error instanceof ApiError && error.status === 419) setIntroError(SESSION_EXPIRED_MESSAGE);
      else setIntroError(FAILED.start);
    } finally {
      setBusyState(null);
    }
  }

  /** Continue (`advance: true`, strict rules for this step) or a plain save (draft rules). True only after a 200. */
  async function submit(kind: "continue" | "save"): Promise<boolean> {
    const tokens = draftTokens.current;
    if (busyRef.current || !tokens) return false;
    if (photoBusy) {
      setNotice({ text: "Wait for your photo to finish uploading, then try again.", tone: "error" });
      return false;
    }
    const found = kind === "continue" && step <= 3 ? { ...validateDraft(values), ...validateStep(step, values, true) } : validateDraft(values);
    if (Object.keys(found).length > 0) {
      showErrors(found, kind);
      return false;
    }

    const sent = values;
    const linkIndexes = sentLinkIndexes(sent);
    const body: DraftUpdate = { ...tokens, step, advance: kind === "continue", fields: toFields(sent) };
    if (photo.kind === "staged") body.photo_id = photo.photo.id;
    else if (photo.kind === "none" && savedPhoto) body.photo_id = null;

    setBusyState(kind);
    setNotice(null);
    setConflict(false);
    try {
      const { message, data } = await coachApi.saveDraft(body);
      applyDraft(data, "saved", sent);
      if (kind === "continue") {
        const next = data.draft.current_step;
        navigated.current = true;
        setStep(next);
        setReached((r) => Math.max(r, next));
      }
      // "Saved" only after the backend confirmed it (FR-036).
      setNotice({ text: message || "Draft saved.", tone: "success" });
      return true;
    } catch (error) {
      await handleFailure(error, linkIndexes, "save", kind);
      return false;
    } finally {
      setBusyState(null);
    }
  }

  async function saveAndExit() {
    if (!(await submit("save"))) return;
    // Confirmed by a 200: Home announces it once (FR-036). Held in memory by CoachStatusProvider only.
    coachStatus.flash({ page: "home", text: "Draft saved." });
    forceNavigate("/home");
  }

  async function confirmDiscard() {
    const tokens = draftTokens.current;
    if (!tokens || busyRef.current) return;
    setBusyState("discard");
    try {
      const { message } = await coachApi.discardDraft(tokens);
      setDiscardOpen(false);
      toIntro(message || "Draft discarded.");
      void coachStatus.refresh();
    } catch (error) {
      setDiscardOpen(false);
      await handleFailure(error, [], "discard");
    } finally {
      setBusyState(null);
    }
  }

  /** Activation from Review (FR-038 to FR-042). Enabled only when the backend says it is available (FR-013). */
  async function activate() {
    if (!activationAvailable || busyRef.current) return;
    if (dirty && !(await submit("save"))) return;
    const tokens = draftTokens.current;
    if (!tokens) return;
    setBusyState("activate");
    setNotice(null);
    try {
      const { message, data } = await coachApi.activate(tokens);
      // The new Active state makes CoachGate go to /coach/dashboard (no dialog: nothing is unsaved).
      coachStatus.apply(data, message || "Your Coach profile is set up.");
    } catch (error) {
      await handleFailure(error, sentLinkIndexes(values), "activate");
    } finally {
      setBusyState(null);
    }
  }

  // ---- render ------------------------------------------------------------------------------------------------

  if (phase === "loading") return <CoachSkeleton />;

  if (phase === "error") {
    return (
      <div className="mx-auto w-full max-w-[560px] px-5 py-16 text-center">
        <div className={`${card} p-8`}>
          <p role="alert" className="text-[16px] leading-[1.55] text-navy">
            We couldn&apos;t load your Coach setup draft. Check your connection and try again.
          </p>
          <button
            type="button"
            onClick={() => {
              setPhase("loading");
              void load("resume");
            }}
            className="btn btn-primary mt-6"
          >
            Try again
          </button>
        </div>
      </div>
    );
  }

  if (phase === "intro") {
    return <Intro headingRef={headingRef} onStart={() => void start()} starting={busy === "start"} notice={introNotice} error={introError} />;
  }

  const firstName = accountName?.first_name ?? auth.user?.profile?.first_name ?? "";
  const lastName = accountName?.last_name ?? auth.user?.profile?.last_name ?? "";
  const meta = STEPS[step - 1];
  const review = step === STEPS.length;
  const remaining = (Object.keys(errors) as ErrorKey[]).filter((k) => errors[k]);
  const summaryText =
    summary && remaining.length > 0
      ? `${remaining.length === 1 ? "One item needs" : `${remaining.length} items need`} attention before you ${summary}.`
      : "";
  const working = busy !== null;

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">Become a Coach</p>
          <p className="mt-1 text-[15px] text-ink">
            Step {step} of {STEPS.length} · <span className="font-semibold text-navy">{meta.title}</span>
          </p>
          {progress !== undefined && <p className="mt-1 text-[13px] text-ink">Draft progress: {progress}%</p>}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => !working && setDiscardOpen(true)}
            aria-disabled={working || undefined}
            className="rounded-full! px-3 py-2 text-[14px] font-semibold text-navy/75 hover:bg-navy/5 hover:text-navy aria-disabled:cursor-not-allowed"
          >
            Discard draft
          </button>
          <button
            type="button"
            onClick={() => void saveAndExit()}
            aria-disabled={working || undefined}
            className="btn btn-secondary ring-1 ring-navy/10 aria-disabled:cursor-progress aria-disabled:opacity-80"
          >
            {busy === "save" ? "Saving…" : "Save and exit"}
          </button>
        </div>
      </div>

      <Stepper step={step} canSelect={(i) => i !== step && (i < step || (i <= reached && !dirty))} onSelect={goTo} />

      <div className={`mt-6 grid items-start gap-6 ${review ? "lg:grid-cols-[minmax(0,1fr)_minmax(0,420px)]" : "lg:grid-cols-[minmax(0,1fr)_minmax(0,360px)]"}`}>
        <section aria-labelledby="step-heading" className={`${card} p-5 sm:p-8`}>
          <h1
            id="step-heading"
            ref={headingRef}
            tabIndex={-1}
            className="font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy sm:text-[32px]"
          >
            {meta.title}
          </h1>
          <p className="mt-1.5 text-[15px] leading-[1.55] text-ink">{meta.intro}</p>

          <form
            noValidate
            aria-labelledby="step-heading"
            aria-busy={working || undefined}
            onSubmit={(e) => {
              e.preventDefault();
              if (review) void activate();
              else void submit("continue");
            }}
            className="mt-7"
          >
            {step === 1 && (
              <ProfileStep values={values} errors={errors} update={update} firstName={firstName} lastName={lastName}>
                <PhotoField
                  value={photo}
                  saved={savedPhoto}
                  savedUrl={savedUrl}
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
            )}
            {step === 2 && <ExpertiseStep values={values} errors={errors} update={update} setFieldError={setFieldError} />}
            {step === 3 && <ExperienceStep values={values} errors={errors} update={update} />}
            {step === 4 && <ReviewStep values={values} hasPhoto={photo.kind !== "none"} onEdit={goTo} />}

            <div role="status" className={summaryText || conflict || notice ? "mt-6 grid gap-3" : undefined}>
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
                  <p className="font-semibold text-error">This draft was changed in another tab or device.</p>
                  <p className="mt-1">Your entries are still here. Loading the latest version replaces the changes you haven&apos;t saved.</p>
                  <button
                    type="button"
                    onClick={() => !working && void load("latest")}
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

            {review && (
              <div className="mt-6 grid gap-3">
                <p className="text-[14px] leading-snug text-ink">
                  Activating sets up your private Coach profile from your saved draft. It isn&apos;t published, and it
                  doesn&apos;t verify your identity or qualifications.
                </p>
                {!activationAvailable && (
                  <p id="co-activate-note" className="flex items-start gap-2.5 rounded-2xl bg-canvas px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-navy/8">
                    <Icon name="info" size={18} className="mt-px shrink-0" />
                    {ACTIVATION_UNAVAILABLE}
                  </p>
                )}
              </div>
            )}

            <div className="mt-8 flex flex-col-reverse gap-3 border-t border-navy/8 pt-6 sm:flex-row sm:items-center sm:justify-between">
              {step > 1 ? (
                <button type="button" onClick={() => goTo(step - 1)} className="btn btn-secondary ring-1 ring-navy/10">
                  <Icon name="chevronLeft" size={18} />
                  Back
                </button>
              ) : (
                <span aria-hidden="true" />
              )}
              {review ? (
                <button
                  type="submit"
                  aria-disabled={!activationAvailable || working || undefined}
                  aria-describedby={!activationAvailable ? "co-activate-note" : undefined}
                  className={`btn btn-primary ${activationAvailable ? "aria-disabled:cursor-progress aria-disabled:opacity-80" : "cursor-not-allowed opacity-55"}`}
                >
                  {busy === "activate" ? "Activating…" : "Activate Coach profile"}
                  <Icon name="check" size={18} />
                </button>
              ) : (
                <button type="submit" aria-disabled={working || undefined} className="btn btn-primary aria-disabled:cursor-progress aria-disabled:opacity-80">
                  {busy === "continue" ? "Saving…" : `Continue to ${STEPS[step].short}`}
                  <Icon name="arrowRight" size={18} className="arrow" />
                </button>
              )}
            </div>
          </form>
        </section>

        <aside aria-label="Profile preview" className={review ? "lg:sticky lg:top-24" : "hidden lg:sticky lg:top-24 lg:block"}>
          <p className="mb-3 flex items-center gap-2 text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">
            {review ? "Your Coach profile preview" : "Live preview"}
          </p>
          <CoachPreviewCard form={values} photoUrl={photoUrl} firstName={firstName} lastName={lastName} compact={!review} />
          <p className="mt-3 text-[13px] leading-snug text-ink">How your Coach profile could appear to learners. It isn&apos;t published.</p>
        </aside>
      </div>

      <ConfirmDialog
        open={discardOpen}
        title="Discard your draft?"
        description={
          <p>This deletes your saved Coach setup draft and any photo added to it. You can start again later, but this can&apos;t be undone.</p>
        }
        cancelLabel="Keep draft"
        confirmLabel="Discard draft"
        busy={busy === "discard"}
        busyLabel="Discarding…"
        destructive
        onCancel={() => setDiscardOpen(false)}
        onConfirm={() => void confirmDiscard()}
      />
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Introduction

const VALUES: { title: string; body: string; icon: IconName; tint: string }[] = [
  {
    title: "Share your knowledge and skills",
    body: "From school subjects to creative hobbies, turn what you know into guidance that helps someone else grow.",
    icon: "academics",
    tint: "bg-sky-pale",
  },
  {
    title: "Connect with learners",
    body: "Reach people who want to learn the subjects and skills you can share, at their own pace.",
    icon: "messages",
    tint: "bg-mint-soft/60",
  },
  {
    title: "Build your coaching presence",
    body: "Present your expertise, experience and qualifications in one clear, professional profile.",
    icon: "grow",
    tint: "bg-peach-soft/60",
  },
];

function Intro({
  headingRef,
  onStart,
  starting,
  notice,
  error,
}: {
  headingRef: React.RefObject<HTMLHeadingElement | null>;
  onStart: () => void;
  starting: boolean;
  notice: string;
  error: string;
}) {
  const startButton = (className: string) => (
    <button type="button" onClick={onStart} aria-disabled={starting || undefined} className={`${className} aria-disabled:cursor-progress aria-disabled:opacity-80`}>
      {starting ? "Starting…" : "Get started"}
      <Icon name="arrowRight" size={18} className="arrow" />
    </button>
  );

  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      <div role="status" className={notice || error ? "mb-6" : undefined}>
        {(notice || error) && (
          <p
            className={`flex items-start gap-2.5 rounded-2xl px-4 py-3 text-[14px] font-medium leading-snug text-navy ring-1 ${
              error ? "bg-white ring-error/40" : "bg-sky-pale/70 ring-sky/60"
            }`}
          >
            <Icon name="info" size={18} className="mt-px shrink-0" />
            {error || notice}
          </p>
        )}
      </div>

      <section aria-labelledby="intro-heading" className="relative overflow-hidden rounded-[28px] bg-navy px-6 py-9 text-white sm:px-10 sm:py-12">
        <IntroArt />
        <div className="relative max-w-[600px]">
          <p className="inline-flex items-center gap-2 rounded-full bg-white/12 px-3 py-1 text-[12px] font-semibold uppercase tracking-[0.08em] text-white">
            <Icon name="coach" size={16} />
            Become a Coach
          </p>
          <h1
            id="intro-heading"
            ref={headingRef}
            tabIndex={-1}
            className="mt-5 text-balance font-serif text-[34px] font-medium leading-[1.06] tracking-[-0.025em] sm:text-[46px]"
          >
            Share what you know. <em className="font-semibold">Become a BrightPath Coach.</em>
          </h1>
          <p className="mt-4 text-pretty text-[16px] leading-[1.6] text-white/85 sm:text-[17px]">
            BrightPath Coaches help people learn across academics, technology, languages, creative skills, careers and
            hobbies. Set up a coaching profile that shows learners who you are and how you can help.
          </p>
          <div className="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-5">
            {startButton("btn btn-secondary gap-2 self-start focus-visible:outline-sky!")}
            <p className="text-[14px] text-white/75">Four short steps · your draft is saved as you go</p>
          </div>
        </div>
      </section>

      <ul className="mt-6 grid gap-4 md:grid-cols-3">
        {VALUES.map(({ title, body, icon, tint }) => (
          <li key={title} className={`${card} rounded-3xl p-6`}>
            <span aria-hidden="true" className={`inline-flex size-11 items-center justify-center rounded-xl text-navy ${tint}`}>
              <Icon name={icon} />
            </span>
            <h2 className="mt-4 text-[17px] font-semibold text-navy">{title}</h2>
            <p className="mt-1.5 text-[15px] leading-[1.55] text-ink">{body}</p>
          </li>
        ))}
      </ul>

      <section aria-labelledby="steps-heading" className={`${card} mt-6 p-6 sm:p-8`}>
        <h2 id="steps-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
          What you&apos;ll set up
        </h2>
        <ol className="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {STEPS.map(({ title, intro }, i) => (
            <li key={title} className="flex gap-3.5 lg:block">
              <span aria-hidden="true" className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-pale text-[15px] font-semibold text-navy">
                {i + 1}
              </span>
              <span className="block lg:mt-3">
                <span className="block text-[16px] font-semibold text-navy">{title}</span>
                <span className="mt-0.5 block text-[14px] leading-snug text-ink">{intro}</span>
              </span>
            </li>
          ))}
        </ol>
        <div className="mt-7 flex flex-col gap-4 border-t border-navy/8 pt-6 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-[14px] leading-snug text-ink">You can save and exit at any step, and review everything before you activate.</p>
          {startButton("btn btn-primary gap-2 self-start sm:self-auto")}
        </div>
      </section>
    </div>
  );
}

function IntroArt() {
  return (
    <svg aria-hidden="true" viewBox="0 0 320 240" fill="none" className="pointer-events-none absolute -right-12 top-1/2 hidden h-[135%] -translate-y-1/2 lg:block">
      <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
      <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
      <circle cx="210" cy="120" r="38" fill="var(--color-mint)" fillOpacity="0.85" />
      <path d="M197 121l9 9 17-19" stroke="#fff" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M10 210 C 90 196, 120 150, 172 128" stroke="var(--color-sun)" strokeOpacity="0.75" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
    </svg>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Progress (steps, not saved progress; "Draft progress" above comes from the backend)

function Stepper({ step, canSelect, onSelect }: { step: number; canSelect: (i: number) => boolean; onSelect: (i: number) => void }) {
  return (
    <nav aria-label="Onboarding steps" className="mt-5">
      <div aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-navy/8 sm:hidden">
        <div className="h-full rounded-full bg-navy transition-[width] duration-300 motion-reduce:transition-none" style={{ width: `${(step / STEPS.length) * 100}%` }} />
      </div>
      <ol className="hidden gap-2 sm:grid sm:grid-cols-4">
        {STEPS.map(({ title }, index) => {
          const i = index + 1;
          const current = i === step;
          const before = i < step;
          const content = (
            <>
              <span
                aria-hidden="true"
                className={`inline-flex size-8 shrink-0 items-center justify-center rounded-full text-[14px] font-semibold transition-colors ${
                  current ? "bg-navy text-white" : before ? "bg-mint-soft text-navy" : "bg-white text-ink ring-1 ring-navy/20"
                }`}
              >
                {i}
              </span>
              <span className={`min-w-0 text-left text-[14px] leading-tight ${current ? "font-semibold text-navy" : "font-medium text-ink"}`}>
                {title}
                <span className="sr-only">{current ? " (current step)" : ""}</span>
              </span>
            </>
          );
          return (
            <li key={title} className={`relative rounded-2xl border-t-[3px] pt-3 ${current ? "border-navy" : before ? "border-mint" : "border-navy/10"}`}>
              {canSelect(i) ? (
                <button type="button" onClick={() => onSelect(i)} className="flex w-full items-center gap-2.5 rounded-xl! py-1 pr-2 hover:bg-navy/5">
                  {content}
                </button>
              ) : (
                <span aria-current={current ? "step" : undefined} className="flex items-center gap-2.5 py-1 pr-2">
                  {content}
                </span>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 1 — Professional profile

type StepProps = { values: DraftForm; errors: FieldErrors; update: (patch: Partial<DraftForm>) => void };

export function ProfileStep({
  values,
  errors,
  update,
  firstName,
  lastName,
  children,
}: StepProps & { firstName: string; lastName: string; children: React.ReactNode }) {
  return (
    <div className="grid gap-7">
      <div className="flex flex-col gap-4 rounded-2xl bg-canvas p-4 ring-1 ring-navy/8 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0">
          <p className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">From your account</p>
          <p className="mt-1 text-[16px] font-semibold text-navy wrap-anywhere">
            {firstName} {lastName}
          </p>
          <p className="mt-0.5 text-[13px] leading-snug text-ink">Your Coach profile uses your account name. You can change it in My Profile.</p>
        </div>
        <GuardedLink
          href="/dashboard/profile"
          className="shrink-0 self-start rounded-full! px-3 py-2 text-[14px] font-semibold text-navy underline-offset-4 hover:underline sm:self-center"
        >
          Go to My Profile
        </GuardedLink>
      </div>

      {children}

      <TextField
        id="co-headline"
        label="Professional headline"
        value={values.headline}
        onChange={(headline) => update({ headline })}
        error={errors.headline}
        maxLength={inputCeiling(LIMITS.headline)}
        count={LIMITS.headline}
        placeholder="e.g. Math coach helping high school students build confidence"
        hint={`One line that sums up what you coach (${LIMITS.headlineMin} to ${LIMITS.headline} characters).`}
      />

      <TextField
        id="co-introduction"
        label="Professional introduction"
        multiline
        rows={5}
        value={values.introduction}
        onChange={(introduction) => update({ introduction })}
        error={errors.introduction}
        maxLength={inputCeiling(LIMITS.introduction)}
        count={LIMITS.introduction}
        hint={`Who you are, what you coach and how you like to teach (${LIMITS.introductionMin} to ${LIMITS.introduction} characters).`}
      />

      <ChoiceGroup id="co-languages" legend="Languages you can coach in" hint="Choose all that apply." error={errors.languages}>
        {LANGUAGES.map(({ code, label }) => {
          const selected = values.languages.includes(code);
          return (
            <Chip
              key={code}
              selected={selected}
              onToggle={() => update({ languages: selected ? values.languages.filter((l) => l !== code) : [...values.languages, code] })}
            >
              {label}
            </Chip>
          );
        })}
      </ChoiceGroup>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 2 — Expertise and skills

export function ExpertiseStep({ values, errors, update, setFieldError }: StepProps & { setFieldError: (key: ErrorKey, message: string | null) => void }) {
  const has = (skill: string) => values.skills.some((s) => skillKey(s) === skillKey(skill));
  const full = values.skills.length >= LIMITS.skills;
  const suggestions = values.learningAreas.flatMap((c) => SUGGESTED_SKILLS[c] ?? []).filter((s, i, all) => all.indexOf(s) === i);

  const addSkill = (skill: string): string | null => {
    const problem = skillError(skill, values.skills);
    if (problem) return problem;
    update({ skills: [...values.skills, skill] });
    return null;
  };
  const removeSkill = (skill: string) => update({ skills: values.skills.filter((s) => s !== skill) });

  return (
    <div className="grid gap-8">
      <fieldset
        id="co-learning-areas"
        tabIndex={-1}
        aria-describedby={`co-learning-areas-hint${errors.learningAreas ? " co-learning-areas-error" : ""}`}
        className="rounded-lg outline-offset-4"
      >
        <legend className="text-[14px] font-semibold text-navy">Learning areas</legend>
        <p id="co-learning-areas-hint" className="mt-1 text-[13px] leading-snug text-ink">
          Choose one or more areas you&apos;d like to coach in.
        </p>
        <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {LEARNING_AREAS.map(({ code, label }) => {
            const area = AREAS.find((a) => a.label === label);
            const selected = values.learningAreas.includes(code);
            return (
              <button
                key={code}
                type="button"
                aria-pressed={selected}
                onClick={() => update({ learningAreas: selected ? values.learningAreas.filter((c) => c !== code) : [...values.learningAreas, code] })}
                className={`relative flex items-start gap-3.5 rounded-2xl! p-4 text-left transition-[box-shadow,background-color] duration-150 ${
                  selected ? "bg-sky-pale/45 ring-2 ring-navy" : "bg-white ring-1 ring-navy/12 hover:bg-canvas hover:ring-navy/30"
                }`}
              >
                <span aria-hidden="true" className={`inline-flex size-10 shrink-0 items-center justify-center rounded-xl ${area?.tint ?? "bg-sky-pale text-navy"}`}>
                  <Icon name={area?.icon ?? "academics"} size={20} />
                </span>
                <span className="min-w-0 pr-6">
                  <span className="block text-[15px] font-semibold text-navy">{label}</span>
                  {area && <span className="mt-0.5 block text-[13px] leading-snug text-ink">{area.blurb}</span>}
                </span>
                <span
                  aria-hidden="true"
                  className={`absolute right-3 top-3 inline-flex size-6 items-center justify-center rounded-full transition-colors ${
                    selected ? "bg-navy text-white" : "ring-1 ring-navy/20"
                  }`}
                >
                  {selected && <Icon name="check" size={14} />}
                </span>
              </button>
            );
          })}
        </div>
        {errors.learningAreas && (
          <p id="co-learning-areas-error" className="mt-2 text-[13px] font-medium text-error">
            <span className="sr-only">Error: </span>
            {errors.learningAreas}
          </p>
        )}
      </fieldset>

      <ChoiceGroup
        id="co-skills"
        legend="Suggested subjects and skills"
        hint={values.learningAreas.length ? "Select any that fit, or add your own below." : "Choose a learning area above to see suggestions."}
        error={errors.skills}
      >
        {suggestions.map((s) => (
          <Chip
            key={s}
            selected={has(s)}
            onToggle={() => {
              if (has(s)) return removeSkill(values.skills.find((x) => skillKey(x) === skillKey(s))!);
              setFieldError("skills", addSkill(s));
            }}
          >
            {s}
          </Chip>
        ))}
      </ChoiceGroup>

      <TagInput
        id="co-skill-input"
        label="Add your own subject or skill"
        hint={full ? `You've added ${LIMITS.skills} skills, the most you can add.` : `Each skill ${LIMITS.skillMin} to ${LIMITS.skill} characters.`}
        onAdd={addSkill}
        disabled={full}
        maxLength={inputCeiling(LIMITS.skill)}
      />

      <div>
        <h2 className="flex items-baseline justify-between text-[14px] font-semibold text-navy">
          Your subjects and skills
          <span className="text-[13px] font-medium tabular-nums text-ink">
            {values.skills.length}/{LIMITS.skills}
          </span>
        </h2>
        {values.skills.length === 0 ? (
          <p className="mt-2 rounded-2xl border border-dashed border-navy/20 px-4 py-4 text-[14px] text-ink">
            Nothing added yet. Selected and added skills appear here.
          </p>
        ) : (
          <ul aria-label="Selected subjects and skills" className="mt-3 flex flex-wrap gap-2">
            {values.skills.map((s) => (
              <li key={s} className="inline-flex min-h-10 max-w-full items-center gap-1 rounded-full bg-navy pl-4 pr-1 text-[14px] font-medium text-white">
                <span className="min-w-0 wrap-anywhere">{s}</span>
                <button
                  type="button"
                  aria-label={`Remove ${s}`}
                  onClick={() => {
                    removeSkill(s);
                    document.getElementById("co-skill-input")?.focus();
                  }}
                  className="inline-flex size-8 shrink-0 items-center justify-center rounded-full! text-white/80 hover:bg-white/15 hover:text-white focus-visible:outline-sky!"
                >
                  <Icon name="close" size={16} />
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 3 — Experience and qualifications (all optional, self-reported)

export function ExperienceStep({ values, errors, update }: StepProps) {
  const setLink = (i: number, value: string) => update({ links: values.links.map((l, j) => (j === i ? value : l)) });
  const inputClass = (bad: boolean) =>
    `h-12 w-full rounded-full! border bg-white pl-11 pr-5 text-[15px] text-navy caret-navy outline-transparent! transition-[border-color,box-shadow] duration-150 placeholder:text-ink/80 ${
      bad ? "border-error focus:shadow-[inset_0_0_0_1px_var(--color-error)]" : "border-navy/55 hover:border-navy/80 focus:border-navy focus:shadow-[inset_0_0_0_1px_var(--color-navy)]"
    }`;

  return (
    <div className="grid gap-7">
      <p className="flex items-start gap-2.5 rounded-2xl bg-canvas px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-navy/8">
        <Icon name="info" size={18} className="mt-px shrink-0" />
        <span>
          Everything here is optional and self-reported: BrightPath doesn&apos;t verify it. Formal qualifications aren&apos;t
          needed to share every kind of skill. Please don&apos;t enter ID numbers, licence numbers or other personal
          documents.
        </span>
      </p>

      <TextField
        id="co-experience"
        label="Relevant experience (optional)"
        multiline
        rows={4}
        value={values.experience}
        onChange={(experience) => update({ experience })}
        error={errors.experience}
        maxLength={inputCeiling(LIMITS.experience)}
        count={LIMITS.experience}
        placeholder="e.g. Four years teaching Grade 10 math; weekend reading volunteer"
        hint="Teaching, coaching, mentoring or professional work related to what you coach."
      />

      <TextField
        id="co-education"
        label="Education (optional)"
        multiline
        rows={2}
        value={values.education}
        onChange={(education) => update({ education })}
        error={errors.education}
        maxLength={inputCeiling(LIMITS.education)}
        count={LIMITS.education}
        placeholder="e.g. BS Mathematics"
      />

      <TextField
        id="co-certifications"
        label="Certifications and qualifications (optional)"
        multiline
        rows={3}
        value={values.certifications}
        onChange={(certifications) => update({ certifications })}
        error={errors.certifications}
        maxLength={inputCeiling(LIMITS.certifications)}
        count={LIMITS.certifications}
        placeholder="e.g. TESOL certificate"
        hint="List names only. No documents are needed."
      />

      <fieldset id="co-links" tabIndex={-1} aria-describedby={`co-links-hint${errors.links ? " co-links-error" : ""}`} className="rounded-lg outline-offset-4">
        <legend className="text-[14px] font-semibold text-navy">Portfolio or professional links (optional)</legend>
        <p id="co-links-hint" className="mt-1 text-[13px] leading-snug text-ink">
          Up to {LIMITS.links} links starting with http:// or https://, such as a portfolio, website or professional profile.
        </p>
        <ul className="mt-3 grid gap-2.5">
          {values.links.map((link, i) => {
            const error = errors[`link${i}`];
            return (
              <li key={i}>
                <div className="flex items-center gap-2">
                  <label htmlFor={`co-link-${i}`} className="sr-only">
                    Link {i + 1}
                  </label>
                  <span className="relative min-w-0 flex-1">
                    <Icon name="link" size={18} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-ink" />
                    <input
                      id={`co-link-${i}`}
                      type="url"
                      inputMode="url"
                      spellCheck={false}
                      value={link}
                      maxLength={inputCeiling(LIMITS.link)}
                      placeholder="https://"
                      onChange={(e) => setLink(i, e.target.value)}
                      aria-invalid={error ? true : undefined}
                      aria-describedby={error ? `co-link-${i}-error` : undefined}
                      className={inputClass(!!error)}
                    />
                  </span>
                  {values.links.length > 1 && (
                    <button
                      type="button"
                      aria-label={`Remove link ${i + 1}`}
                      onClick={() => update({ links: values.links.filter((_, j) => j !== i) })}
                      className="inline-flex size-11 shrink-0 items-center justify-center rounded-full! text-ink hover:bg-navy/5 hover:text-navy"
                    >
                      <Icon name="close" size={18} />
                    </button>
                  )}
                </div>
                {error && (
                  <p id={`co-link-${i}-error`} className="mt-2 text-[13px] font-medium text-error">
                    <span className="sr-only">Error: </span>
                    {error}
                  </p>
                )}
              </li>
            );
          })}
        </ul>
        {errors.links && (
          <p id="co-links-error" className="mt-2 text-[13px] font-medium text-error">
            <span className="sr-only">Error: </span>
            {errors.links}
          </p>
        )}
        {values.links.length < LIMITS.links && (
          <button
            type="button"
            onClick={() => update({ links: [...values.links, ""] })}
            className="mt-3 inline-flex items-center gap-1.5 rounded-full! px-2 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5"
          >
            <Icon name="plus" size={18} />
            Add another link
          </button>
        )}
      </fieldset>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 4 — Review (FR-023, FR-024)

function ReviewStep({ values, hasPhoto, onEdit }: { values: DraftForm; hasPhoto: boolean; onEdit: (step: number) => void }) {
  const links = values.links.map((l) => l.trim()).filter(Boolean);
  return (
    <div className="grid gap-5">
      <Summary title="Professional profile" onEdit={() => onEdit(1)}>
        <Row term="Photo" value={hasPhoto ? "Added" : ""} />
        <Row term="Headline" value={values.headline} />
        <Row term="Introduction" value={values.introduction} clamp />
        <Row term="Languages" value={values.languages.map(languageLabel).join(", ")} />
      </Summary>

      <Summary title="Expertise and skills" onEdit={() => onEdit(2)}>
        <Row term="Learning areas" value={values.learningAreas.map(learningAreaLabel).join(", ")} />
        <Row term="Subjects and skills" value={values.skills.join(", ")} />
      </Summary>

      <Summary title="Experience and qualifications" onEdit={() => onEdit(3)}>
        <Row term="Experience (self-reported)" value={values.experience} clamp />
        <Row term="Education (self-reported)" value={values.education} />
        <Row term="Certifications (self-reported)" value={values.certifications} />
        <Row term="Links (self-reported)" value={links.join("\n")} />
      </Summary>

      <EmailStatus />
    </div>
  );
}

/**
 * The account's email verification status (Feature 003 FR-036). It states only the status and offers the send action;
 * whether activation is available is decided by the backend (`coach.activation.available`), so nothing here promises
 * that verifying changes it. After the backend reports the account verified, the Coach status is re-read.
 */
function EmailStatus() {
  const { user } = useAuth();
  const { coach, refresh } = useCoachStatus();
  if (!user) return null;
  const verified = user.email_verified_at !== null;
  // Feature 003 US6-3: named as a requirement only while activation is unavailable and the email is unverified;
  // it never promises that verifying alone makes activation available (FR-036).
  const requirementUnmet = !verified && coach?.activation?.available !== true;

  return (
    <section aria-labelledby="co-email-heading" className="rounded-2xl p-5 ring-1 ring-navy/10">
      <h2 id="co-email-heading" className="text-[16px] font-semibold text-navy">
        Account
      </h2>
      <dl className="mt-3 grid gap-3">
        <Row term="Email address" value={verified ? "Verified" : "Not verified"} />
      </dl>
      {requirementUnmet && (
        <p className="mt-3 text-[14px] leading-snug text-ink">
          A verified email address is one of the requirements for Coach activation. Verifying it doesn&apos;t make
          activation available on its own.
        </p>
      )}
      {!verified && <EmailVerificationPrompt onVerified={() => void refresh()} className="mt-4" />}
    </section>
  );
}

function Summary({ title, onEdit, children }: { title: string; onEdit: () => void; children: React.ReactNode }) {
  return (
    <section className="rounded-2xl p-5 ring-1 ring-navy/10">
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-[16px] font-semibold text-navy">{title}</h2>
        <button
          type="button"
          onClick={onEdit}
          className="inline-flex items-center gap-1.5 rounded-full! px-3 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5"
        >
          <Icon name="edit" size={16} />
          Edit<span className="sr-only"> {title.toLowerCase()}</span>
        </button>
      </div>
      <dl className="mt-3 grid gap-3">{children}</dl>
    </section>
  );
}

function Row({ term, value, clamp }: { term: string; value: string; clamp?: boolean }) {
  const v = value.trim();
  return (
    <div className="grid gap-0.5 sm:grid-cols-[160px_minmax(0,1fr)] sm:gap-4">
      <dt className="text-[13px] font-semibold text-ink">{term}</dt>
      <dd className={`whitespace-pre-line text-[14px] leading-[1.55] wrap-anywhere ${v ? "text-navy" : "italic text-ink"} ${clamp ? "line-clamp-3" : ""}`}>
        {v || "Not provided"}
      </dd>
    </div>
  );
}
