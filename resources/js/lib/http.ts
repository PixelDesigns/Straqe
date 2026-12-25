export function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    return decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
}

export type JsonResult<T> =
    | { ok: true; data: T }
    | {
          ok: false;
          status: number;
          errors: Record<string, string[]>;
          message?: string;
          data?: unknown;
      };

/**
 * For small requests beside Inertia: pickers, autosave, locks. A failure is
 * part of the result, status 0 means that the server could not be reached.
 */
export async function requestJson<T>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    body?: unknown,
): Promise<JsonResult<T>> {
    try {
        const headers = {
            Accept: 'application/json',
            // The browser itself writes the type of a form with files.
            ...(body instanceof FormData
                ? {}
                : { 'Content-Type': 'application/json' }),
            'X-XSRF-TOKEN': xsrfToken(),
        };
        const init: RequestInit =
            method === 'GET'
                ? { headers }
                : {
                      method,
                      headers,
                      body:
                          body instanceof FormData
                              ? body
                              : JSON.stringify(body ?? {}),
                  };
        const response = await fetch(url, init);
        // The server answered: the session's clock starts again (SessionGuard.vue).
        window.dispatchEvent(new Event('cms:server'));
        const data = (await response.json()) as T & {
            errors?: Record<string, string[]>;
            message?: string;
        };

        return response.ok
            ? { ok: true, data }
            : {
                  ok: false,
                  status: response.status,
                  errors: data.errors ?? {},
                  message: data.message,
                  data,
              };
    } catch {
        return { ok: false, status: 0, errors: {} };
    }
}
