import { API_BASE_URL } from '../config/env';
import { getAuthToken } from '../storage/secureStorage';

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  payload?: unknown;

  constructor(message: string, status: number, errors?: Record<string, string[]>, payload?: unknown) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.payload = payload;
  }
}

export function extractFieldErrors(err: unknown): Record<string, string> {
  const mapped: Record<string, string> = {};
  if (err instanceof ApiError && err.errors) {
    Object.entries(err.errors).forEach(([key, msgs]) => {
      if (Array.isArray(msgs) && msgs.length > 0) {
        mapped[key] = msgs[0];
      }
    });
  }
  return mapped;
}

export function extractErrorMessage(err: unknown, fallback = 'Something went wrong.'): string {
  if (err instanceof ApiError) {
    if (err.errors) {
      const firstKey = Object.keys(err.errors)[0];
      if (firstKey && err.errors[firstKey]?.length) {
        return err.errors[firstKey][0];
      }
    }
    return err.message || fallback;
  }
  if (err instanceof Error) {
    if (err.message.includes('Network request failed')) {
      return 'Unable to reach server. Check your connection or backend URL.';
    }
    return err.message;
  }
  return fallback;
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  isMultipart?: boolean;
  skipAuth?: boolean;
}

function parseJsonResponse(text: string): any {
  try {
    return text ? JSON.parse(text) : {};
  } catch {
    return { message: text || 'Unexpected server response.' };
  }
}

function multipartXhrRequest<T>(
  url: string,
  method: string,
  headers: Record<string, string>,
  formData: FormData
): Promise<T> {
  // Expo SDK 58's WinterCG fetch rejects RN { uri, name, type } FormData parts; native XHR handles them cleanly.
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open(method, url);

    Object.entries(headers).forEach(([key, value]) => {
      if (key.toLowerCase() !== 'content-type') {
        xhr.setRequestHeader(key, value);
      }
    });

    xhr.onload = () => {
      const json = parseJsonResponse(xhr.responseText);
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve(json as T);
      } else {
        reject(
          new ApiError(
            json?.message || `Request failed (${xhr.status})`,
            xhr.status,
            json?.errors,
            json
          )
        );
      }
    };

    xhr.onerror = () => reject(new Error('Network request failed'));
    xhr.ontimeout = () => reject(new Error('Request timed out'));
    xhr.send(formData as any);
  });
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, isMultipart = false, skipAuth = false } = options;

  const headers: Record<string, string> = {
    Accept: 'application/json',
  };

  if (!isMultipart) {
    headers['Content-Type'] = 'application/json';
  }

  if (!skipAuth) {
    const token = await getAuthToken();
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }
  }

  const url = `${API_BASE_URL}${path}`;

  if (isMultipart && body instanceof FormData) {
    return multipartXhrRequest<T>(url, method, headers, body);
  }

  const response = await fetch(url, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });

  const text = await response.text();
  const json = parseJsonResponse(text);

  if (!response.ok) {
    throw new ApiError(
      json?.message || `Request failed (${response.status})`,
      response.status,
      json?.errors,
      json
    );
  }

  return json as T;
}
