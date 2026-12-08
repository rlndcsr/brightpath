// Client for the BrightPath API (specs/001-account-foundation/contracts/auth-api.md and profile-api.md).
//
// - Cookie-based Sanctum SPA authentication: every request includes credentials; no bearer tokens.
// - Every POST and PATCH carries X-XSRF-TOKEN from the XSRF-TOKEN cookie. A 419 (the request was refused
//   before it was processed) triggers exactly one CSRF refresh and one retry; nothing else is retried
//   automatically (FR-074, FR-092).
// - Responses are never cached, nothing is logged, and nothing is written to Web Storage (FR-077).
// - The backend is authoritative for every rule; this module only transports requests.

const API_URL = (process.env.NEXT_PUBLIC_API_URL ?? "").replace(/\/+$/, "");
const TIMEOUT_MS = 15_000;

export type Account = {
  id: number;
  email: string;
  email_verified_at: string | null;
  status: string;
  profile: { first_name: string; last_name: string } | null;
};

export type ErrorBody = { message?: string; errors?: Record<string, string[]> };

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
  const headers: Record<string, string> = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };
  if (method !== "GET") {
    headers["Content-Type"] = "application/json";
    const token = readXsrfToken();
    if (token) headers["X-XSRF-TOKEN"] = token;
  }

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  try {
    return await fetch(`${API_URL}${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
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

export type RegisterInput = {
  first_name: string;
  last_name: string;
  email: string;
  password: string;
  password_confirmation: string;
};

export type LoginInput = { email: string; password: string; remember: boolean };

export const authApi = {
  me: () => request<{ data: Account }>("GET", "/api/v1/auth/me"),
  register: (input: RegisterInput) => request<{ message: string; data: Account }>("POST", "/api/v1/auth/register", input),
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
