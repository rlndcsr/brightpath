// Client for the BrightPath API (specs/001-account-foundation/contracts/auth-api.md and profile-api.md).
//
// - Cookie-based Sanctum SPA authentication: every request includes credentials; no bearer tokens.
// - Every POST and PATCH carries X-XSRF-TOKEN from the XSRF-TOKEN cookie. A 419 (the request was refused
//   before it was processed) triggers exactly one CSRF refresh and one retry; nothing else is retried
//   automatically (FR-074, FR-092).
// - Responses are never cached, nothing is logged, and nothing is written to Web Storage (FR-077).
// - The backend is authoritative for every rule; this module only transports requests.
// - Feature 002 (specs/002-coach-onboarding/contracts/coach-api.md) adds the Coach endpoints and one multipart path
//   (photo upload): a FormData body is sent as-is, so the browser sets the boundary; CSRF and credentials are the same.

const API_URL = (process.env.NEXT_PUBLIC_API_URL ?? "").replace(/\/+$/, "");
const TIMEOUT_MS = 15_000;
/** A photo upload carries up to 2 MiB and is validated and re-encoded by the backend before it answers. */
const UPLOAD_TIMEOUT_MS = 60_000;

export type Account = {
  id: number;
  email: string;
  email_verified_at: string | null;
  status: string;
  profile: { first_name: string; last_name: string } | null;
};

/**
 * Error body. Feature 003 adds `code` (confirm and the already-verified send), `reason` and `retry_after` (application
 * delivery limits and the failed-confirmation limit), and `data` (the 503 `unconfirmed` send).
 */
export type ErrorBody = {
  message?: string;
  errors?: Record<string, string[]>;
  code?: string;
  reason?: string;
  retry_after?: number;
  data?: { delivery?: string; retry_after?: number };
};

/** The server answered with a non-2xx status. */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly body: ErrorBody,
    readonly retryAfter: number | null,
  ) {
    super(body.message ?? `Request failed with status ${status}`);
    this.name = "ApiError";
  }
}

/** No response arrived (offline, timeout, CORS refusal, or server unreachable). */
export class NetworkError extends Error {
  constructor() {
    super("Network request failed");
    this.name = "NetworkError";
  }
}

function readXsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
  return match ? decodeURIComponent(match[1]) : null;
}

type Method = "GET" | "POST" | "PATCH";

async function send(method: Method, path: string, body?: unknown): Promise<Response> {
  const multipart = typeof FormData !== "undefined" && body instanceof FormData;
  const headers: Record<string, string> = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };
  if (method !== "GET") {
    // Multipart: no manual Content-Type, so the browser adds the boundary (contracts §0.1).
    if (!multipart) headers["Content-Type"] = "application/json";
    const token = readXsrfToken();
    if (token) headers["X-XSRF-TOKEN"] = token;
  }

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), multipart ? UPLOAD_TIMEOUT_MS : TIMEOUT_MS);
  try {
    return await fetch(`${API_URL}${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : multipart ? (body as FormData) : JSON.stringify(body),
      credentials: "include",
      cache: "no-store",
      signal: controller.signal,
    });
  } catch {
    throw new NetworkError();
  } finally {
    clearTimeout(timer);
  }
}

/** Obtain the XSRF-TOKEN cookie (and a session) unless one is already present. */
export async function ensureCsrf(force = false): Promise<void> {
  if (!force && readXsrfToken()) return;
  const response = await send("GET", "/sanctum/csrf-cookie");
  if (!response.ok) throw await toApiError(response);
}

async function toApiError(response: Response): Promise<ApiError> {
  let body: ErrorBody = {};
  try {
    body = (await response.json()) as ErrorBody;
  } catch {
    // Non-JSON error body: keep the status only.
  }
  const header = Number(response.headers.get("Retry-After"));
  const fromMessage = Number(body.message?.match(/(\d+)\s+seconds?/)?.[1]);
  const retryAfter = Number.isFinite(header) && header > 0 ? header : Number.isFinite(fromMessage) ? fromMessage : null;
  return new ApiError(response.status, body, retryAfter);
}

async function request<T>(method: Method, path: string, body?: unknown): Promise<T> {
  if (method !== "GET") await ensureCsrf();

  let response = await send(method, path, body);
  if (response.status === 419 && method !== "GET") {
    await ensureCsrf(true);
    response = await send(method, path, body);
  }

  if (!response.ok) throw await toApiError(response);
  return (await response.json()) as T;
}

/** GET that returns the body as a Blob (owner-only photo retrieval; contracts §5.2). Same headers and credentials. */
async function requestBlob(path: string): Promise<Blob> {
  const response = await send("GET", path);
  if (!response.ok) throw await toApiError(response);
  return response.blob();
}

export type RegisterInput = {
  first_name: string;
  last_name: string;
  email: string;
  password: string;
  password_confirmation: string;
};

export type LoginInput = { email: string; password: string; remember: boolean };

/**
 * `meta.verification_email` of the 201 registration response (Feature 003 contracts/verification-api.md §3). The
 * registration and the session succeed in every case; this only says what happened to the verification email.
 */
export type VerificationEmailMeta =
  | { delivery: "sent"; expires_in_minutes: number; retry_after: number }
  | { delivery: "unconfirmed"; retry_after: number }
  | { delivery: "rate_limited"; retry_after: number }
  | { delivery: "unavailable" };

export type RegisterResponse = {
  message: string;
  data: Account;
  meta?: { verification_email?: VerificationEmailMeta };
};

export const authApi = {
  me: () => request<{ data: Account }>("GET", "/api/v1/auth/me"),
  register: (input: RegisterInput) => request<RegisterResponse>("POST", "/api/v1/auth/register", input),
  login: (input: LoginInput) => request<{ message: string; data: Account }>("POST", "/api/v1/auth/login", input),
  logout: () => request<{ message: string }>("POST", "/api/v1/auth/logout"),
};

/** Editable personal fields (data-model.md ProfileRepresentation.profile). Optional ones may be null. */
export type ProfileFields = {
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
  display_name: string | null;
  bio: string | null;
  mobile_number: string | null;
};

/** The owner's private profile (data-model.md ProfileRepresentation). Account fields are read-only. */
export type Profile = {
  profile: ProfileFields;
  account: { email: string; email_verified_at: string | null; status: string; created_at: string | null };
};

export type ProfileUpdate = Partial<ProfileFields>;

export const profileApi = {
  get: () => request<{ data: Profile }>("GET", "/api/v1/profile"),
  update: (input: ProfileUpdate) => request<{ message: string; data: Profile }>("PATCH", "/api/v1/profile", input),
};

// ---------------------------------------------------------------------------------------------------------------
// Email verification (Feature 003; contracts/verification-api.md §1 and §2). The backend is authoritative for every
// verification state. The expected outcomes of the contract are returned as typed values; everything else (401, 403,
// 419 after the one CSRF retry, 5xx, network) is thrown as ApiError or NetworkError, as for every other endpoint.
// The verification token is only ever sent in the confirm request body: it is never logged, never put in a URL, never
// stored, and never kept in an error (ApiError holds only the response).

/** Shown when a 429 or 503 carries no usable wait (defensive; the backend always sends one). */
const DEFAULT_RETRY_AFTER = 60;

export type SendVerificationOutcome =
  | { kind: "sent"; message: string; expiresInMinutes: number; retryAfter: number }
  | { kind: "already_verified"; message: string }
  /** `throttle` is the route limiter (10 per minute), which carries no application `reason`. */
  | { kind: "rate_limited"; reason: "cooldown" | "hourly_limit" | "throttle"; message: string; retryAfter: number }
  | { kind: "unconfirmed"; message: string; retryAfter: number };

export type ConfirmVerificationOutcome =
  | { kind: "verified"; user: Account }
  | { kind: "already_verified"; user: Account }
  | { kind: "expired" }
  /** SC-1 Option A: one generic outcome for every invalid case; the cause is never known to the client. */
  | { kind: "invalid" }
  | { kind: "rate_limited"; retryAfter: number };

function retryAfterOf(error: ApiError): number {
  const fromBody = error.body.retry_after ?? error.body.data?.retry_after;
  const value = typeof fromBody === "number" && fromBody > 0 ? fromBody : error.retryAfter;
  return value !== null && value > 0 ? Math.ceil(value) : DEFAULT_RETRY_AFTER;
}

const VERIFICATION = "/api/v1/auth/email-verification";

export const verificationApi = {
  /** §1: request a verification email for the signed-in account. No body: nothing can name an account or address. */
  async send(): Promise<SendVerificationOutcome> {
    try {
      const { message, data } = await request<{
        message: string;
        data: { delivery: "sent"; expires_in_minutes: number; retry_after: number };
      }>("POST", VERIFICATION, {});
      return { kind: "sent", message, expiresInMinutes: data.expires_in_minutes, retryAfter: Math.max(1, data.retry_after) };
    } catch (error) {
      if (!(error instanceof ApiError)) throw error;
      const message = error.body.message ?? "";
      if (error.status === 409 && error.body.code === "already_verified") return { kind: "already_verified", message };
      if (error.status === 429) {
        const reason = error.body.reason === "cooldown" || error.body.reason === "hourly_limit" ? error.body.reason : "throttle";
        return { kind: "rate_limited", reason, message, retryAfter: retryAfterOf(error) };
      }
      if (error.status === 503 && error.body.data?.delivery === "unconfirmed") {
        return { kind: "unconfirmed", message, retryAfter: retryAfterOf(error) };
      }
      throw error;
    }
  },

  /** §2: confirm with the link token. The token travels only in this request body. */
  async confirm(token: string): Promise<ConfirmVerificationOutcome> {
    try {
      const { data } = await request<{ message: string; data: { status: "verified" | "already_verified"; user: Account } }>(
        "POST",
        `${VERIFICATION}/confirm`,
        { token },
      );
      return { kind: data.status === "verified" ? "verified" : "already_verified", user: data.user };
    } catch (error) {
      if (!(error instanceof ApiError)) throw error;
      if (error.status === 422 && error.body.code === "expired") return { kind: "expired" };
      if (error.status === 422) return { kind: "invalid" };
      if (error.status === 429) return { kind: "rate_limited", retryAfter: retryAfterOf(error) };
      throw error;
    }
  },
};

// ---------------------------------------------------------------------------------------------------------------
// Coach (Feature 002; contracts/coach-api.md §0 to §7). Shapes mirror the contract; the backend is authoritative for
// state, capabilities, validation and every message shown to the user.

/** Backend-confirmed Coach state (contracts §1). */
export type CoachState = "none" | "draft" | "active" | "paused" | "ineligible" | "deactivated" | "suspended";
export type CoachEntry = "introduction" | "onboarding" | "dashboard" | "profile";
export type LifecycleStatus = "active" | "paused" | "deactivated" | "suspended";

/** Effective capabilities computed by the backend (contracts §0.6). Display only: never enforcement. */
export type CoachCapabilities = {
  start_onboarding: boolean;
  edit_draft: boolean;
  activate: boolean;
  view_dashboard: boolean;
  view_profile: boolean;
  edit_profile: boolean;
  manage_photo: boolean;
  pause: boolean;
  resume: boolean;
  deactivate: boolean;
  reactivate: boolean;
  /** Feature 004 FR-006. */
  view_services: boolean;
  manage_services: boolean;
  publish_services: boolean;
};

/** `GET /api/v1/coach` (contracts §1). `status_revision` is omitted for none, draft and suspended. */
export type CoachStatus = {
  state: CoachState;
  entry: CoachEntry;
  lifecycle_status: LifecycleStatus | null;
  status_revision?: number;
  /** Present only for `suspended`: the generic explanation, identical for every Suspended Coach (FR-090). */
  status_explanation?: string;
  draft: { resume_step: number } | null;
  activation: { available: boolean } | null;
  capabilities: CoachCapabilities;
};

/** Read-only, from the personal profile (FR-005). */
export type AccountName = { first_name: string; last_name: string };

/** An opaque photo reference: no path, URL, size or file name (contracts §0.6). */
export type PhotoRef = { id: string; width: number; height: number };

/** Codes from contracts §8 for languages and learning areas; skills are display names. */
export type CoachProfileFields = {
  headline: string | null;
  introduction: string | null;
  languages: string[];
  learning_areas: string[];
  skills: string[];
  experience: string | null;
  education: string | null;
  certifications: string | null;
  portfolio_links: string[];
};

export type CoachFieldKey = keyof CoachProfileFields;

/** contracts §2.1. Any field may be null or empty in a draft. */
export type OnboardingDraft = {
  draft_id: string;
  revision: number;
  current_step: number;
  resume_step: number;
  fields: CoachProfileFields;
  /** The draft's attached photo. A staged upload is not part of the draft until a save attaches it. */
  photo: PhotoRef | null;
  /** Draft progress (FR-070), when present. Never the Coach profile's completeness. */
  progress?: number;
};

export type OnboardingDraftData = { draft: OnboardingDraft; account_name: AccountName };

/** Generation ID and revision: the stale-request tokens of a draft (contracts §2.3, §2.4, §3). */
export type DraftTokens = { draft_id: string; revision: number };

/** contracts §2.3. `fields` keys absent = unchanged; `photo_id` absent = unchanged, null = remove. */
export type DraftUpdate = DraftTokens & {
  step: number;
  advance?: boolean;
  fields?: Partial<CoachProfileFields>;
  photo_id?: string | null;
};

/** contracts §4.1. `revision` is omitted when `read_only`; `status_explanation` only for `suspended`. */
export type CoachProfile = {
  profile: CoachProfileFields & { photo: PhotoRef | null };
  account_name: AccountName;
  lifecycle_status: LifecycleStatus;
  read_only: boolean;
  revision?: number;
  status_explanation?: string;
};

export type CoachProfileUpdate = { revision: number; fields?: Partial<CoachProfileFields>; photo_id?: string | null };

/** contracts §6. The only metric value is the Published Services count (Feature 004 FR-056). */
export type CoachDashboardData = {
  lifecycle_status: LifecycleStatus;
  status_revision: number;
  summary: { account_name: AccountName; headline: string | null; skills: string[]; photo: PhotoRef | null };
  completeness: {
    percent: number;
    components: { key: string; weight: number; complete: boolean }[];
    suggestions: string[];
  };
  checklist: { key: string; state: "complete" | "incomplete" | "coming_soon" }[];
  verification: { type: string; status: string; available: boolean }[];
  /** Services whose stored status is Published, whether or not they are currently available. */
  services: { published_count: number };
};

/** Exact error messages of contracts §0.4 that the client must tell apart. */
export const COACH_MESSAGES = {
  accountInactive: "This account can't be used right now.",
  capabilityDenied: "This isn't available for your Coach profile right now.",
  activationUnavailable: "Coach activation isn't available yet. Your draft is saved.",
  noDraft: "No onboarding draft found.",
  noProfile: "No Coach profile found.",
  photoNotFound: "Photo not found.",
  stale: "This was changed somewhere else. Load the latest version and try again.",
  profileExists: "You already have a Coach profile.",
  draftExists: "You already have an onboarding draft.",
  statusConflict: "This change can't be made from your current status.",
  photoUnusable: "This photo can't be used. Upload it again.",
} as const;

export type CoachConflict = "stale" | "profile_exists" | "draft_exists" | "status" | "photo" | "unknown";

/** Classifies a 409 by its contract message (contracts §0.4). */
export function coachConflict(error: ApiError): CoachConflict {
  switch (error.body.message) {
    case COACH_MESSAGES.stale:
      return "stale";
    case COACH_MESSAGES.profileExists:
      return "profile_exists";
    case COACH_MESSAGES.draftExists:
      return "draft_exists";
    case COACH_MESSAGES.statusConflict:
      return "status";
    case COACH_MESSAGES.photoUnusable:
      return "photo";
    default:
      return "unknown";
  }
}

const COACH = "/api/v1/coach";
const DRAFT = `${COACH}/onboarding-draft`;
const photoPath = (id: string) => `${COACH}/photos/${encodeURIComponent(id)}`;

type Lifecycle = "pause" | "resume" | "reactivate" | "deactivate";

export const coachApi = {
  /** §1: state, entry and capabilities. */
  status: () => request<{ data: CoachStatus }>("GET", COACH),

  /** §2.1 to §2.4: the onboarding draft. */
  getDraft: () => request<{ data: OnboardingDraftData }>("GET", DRAFT),
  startDraft: () => request<{ message: string; data: OnboardingDraftData }>("POST", DRAFT, {}),
  saveDraft: (input: DraftUpdate) => request<{ message: string; data: OnboardingDraftData }>("PATCH", DRAFT, input),
  discardDraft: (tokens: DraftTokens) => request<{ message: string }>("POST", `${DRAFT}/discard`, tokens),

  /** §3: initial activation. 201 returns the §1 shape for the new state. */
  activate: (tokens: DraftTokens) => request<{ message: string; data: CoachStatus }>("POST", `${DRAFT}/activate`, tokens),

  /** §4: the professional profile (Increment 3). */
  getProfile: () => request<{ data: CoachProfile }>("GET", `${COACH}/profile`),
  updateProfile: (input: CoachProfileUpdate) => request<{ message: string; data: CoachProfile }>("PATCH", `${COACH}/profile`, input),

  /** §5: professional photo. Upload is multipart with exactly one file field, `photo`; the result is staged. */
  uploadPhoto: (file: File) => {
    const form = new FormData();
    form.append("photo", file);
    return request<{ data: { photo: PhotoRef } }>("POST", `${COACH}/photos`, form);
  },
  /** Owner-only image bytes; shown through a local object URL, never a public address (FR-057). */
  photo: (id: string) => requestBlob(photoPath(id)),
  discardPhoto: (id: string) => request<{ message: string }>("POST", `${photoPath(id)}/discard`, {}),

  /** §6: the Coach Dashboard (Increment 3). */
  dashboard: () => request<{ data: CoachDashboardData }>("GET", `${COACH}/dashboard`),

  /** §7: lifecycle. Pause, Resume and Reactivate send `status_revision`; Deactivate sends `{}`. */
  lifecycle: (action: Lifecycle, statusRevision?: number) =>
    request<{ message: string; data: CoachStatus }>(
      "POST",
      `${COACH}/participation/${action}`,
      action === "deactivate" ? {} : { status_revision: statusRevision },
    ),
};

// ---------------------------------------------------------------------------------------------------------------
// Coach services (Feature 004; specs/004-coach-service-management/contracts/services-api.md). The backend is
// authoritative for status, capabilities, validation, availability and every message.

export type ServiceStatus = "draft" | "published" | "unpublished" | "archived";
export type ExperienceLevel = "beginner" | "intermediate" | "advanced" | "all_levels";
export type DeliveryFormat = "online" | "face_to_face" | "both";
export type Place = { id: string; name: string };
/** A province or equivalent area with its city or municipality. No street address exists (FR-012). */
export type ServiceLocation = { area: Place; city: Place | null };

export type ServiceFields = {
  title: string | null;
  learning_area: string | null;
  description: string | null;
  skills: string[];
  experience_level: ExperienceLevel | null;
  outcomes: string[];
  preparation: string | null;
  delivery_format: DeliveryFormat | null;
  location: ServiceLocation | null;
  duration_minutes: number | null;
  /** An exact decimal string, e.g. "750.00"; never a number (FR-014). */
  price: string | null;
};

export type ServiceFieldKey = keyof ServiceFields;
export type ServiceSummaryFields = Pick<ServiceFields, "title" | "learning_area" | "delivery_format" | "duration_minutes" | "price">;

/** What still prevents publication (contracts §2). */
export type ServiceIssue = { field: ServiceFieldKey; kind: "missing" | "invalid" | "outdated" | "unavailable"; message: string };

export type AvailabilityReason =
  | "coach_suspended"
  | "coach_deactivated"
  | "coach_unavailable"
  | "coach_paused"
  | "restricted"
  | "not_published"
  | "outdated_learning_area"
  | "outdated_location"
  | "location_unavailable"
  | "incomplete";

/** contracts §2. `restriction` holds only the generic notice and an explanation authorized for the Coach (FR-068). */
export type CoachService<F = ServiceFields> = {
  id: string;
  status: ServiceStatus;
  revision: number;
  updated_at: string | null;
  fields: F;
  issues: ServiceIssue[];
  availability: { ready: boolean; reasons: AvailabilityReason[] };
  restriction: { notice: string; explanation: string | null } | null;
  actions: { edit: boolean; publish: boolean; unpublish: boolean; archive: boolean };
};

export type ServiceListItem = CoachService<ServiceSummaryFields>;
export type ServiceFilter = "all" | ServiceStatus;

/** `counts` cover all saved services; `total` is the number matching the search and filter (FR-050). */
export type ServiceListData = {
  data: ServiceListItem[];
  meta: { page: number; per_page: number; total: number; last_page: number; counts: Record<ServiceFilter, number> };
};

/** What the editor submits: the location is sent as identifiers only. */
export type ServiceInput = Omit<ServiceFields, "location"> & { location: { area_id: string; city_id: string | null } | null };

export type LocationArea = Place & { cities: Place[] };

type ServiceSaved = { message: string; data: CoachService };

const SERVICES = `${COACH}/services`;
const servicePath = (id: string) => `${SERVICES}/${encodeURIComponent(id)}`;

export const SERVICE_NOT_FOUND = "Service not found.";

/** The service carried by a 409 `already_created`: this creation succeeded earlier with other information. */
export function alreadyCreated(error: ApiError): CoachService | null {
  if (error.status !== 409 || error.body.code !== "already_created") return null;
  return (error.body.data as unknown as CoachService | undefined) ?? null;
}

export const servicesApi = {
  list: ({ status, search, page }: { status: ServiceFilter; search: string; page: number }) => {
    const query = new URLSearchParams({ status, page: String(page) });
    if (search) query.set("search", search);
    return request<ServiceListData>("GET", `${SERVICES}?${query}`);
  },
  get: (id: string) => request<{ data: CoachService }>("GET", servicePath(id)),
  /** The same `creation_key` creates at most one service, so a lost response can be repeated safely (FR-024). */
  create: (input: { creation_key: string; intent: "draft" | "publish"; fields: ServiceInput }) => request<ServiceSaved>("POST", SERVICES, input),
  update: (id: string, input: { revision: number; fields: ServiceInput }) => request<ServiceSaved>("PATCH", servicePath(id), input),
  /** With `fields`, the changes and the Published status are saved together (FR-032). */
  publish: (id: string, input: { revision: number; fields?: ServiceInput }) => request<ServiceSaved>("POST", `${servicePath(id)}/publish`, input),
  unpublish: (id: string, revision: number) => request<ServiceSaved>("POST", `${servicePath(id)}/unpublish`, { revision }),
  archive: (id: string, revision: number) => request<ServiceSaved>("POST", `${servicePath(id)}/archive`, { revision }),
  /** Supported places. No areas means that no location reference is installed; a damaged one is a 503. */
  locations: () => request<{ data: { edition: string | null; areas: LocationArea[] } }>("GET", `${COACH}/service-locations`),
};
