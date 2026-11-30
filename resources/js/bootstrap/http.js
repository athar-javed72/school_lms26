function readMeta(name) {
    const el = document.querySelector(`meta[name="${name}"]`);
    return el ? el.getAttribute('content') || '' : '';
}

export class HttpEnvelopeError extends Error {
    constructor({ status, message, errors = {}, code = 'core.server_error', correlationId = '' }) {
        super(message || 'Request failed.');
        this.name = 'HttpEnvelopeError';
        this.status = status;
        this.errors = errors;
        this.code = code;
        this.correlationId = correlationId;
    }
}

export async function request(url, options = {}) {
    const {
        method = 'GET',
        body = undefined,
        headers = {},
        idempotencyKey = null,
        signal = undefined,
    } = options;

    const requestHeaders = new Headers({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...headers,
    });

    const csrfToken = readMeta('csrf-token');
    if (csrfToken && method.toUpperCase() !== 'GET') {
        requestHeaders.set('X-CSRF-TOKEN', csrfToken);
    }

    const correlationId = readMeta('correlation-id');
    if (correlationId) {
        requestHeaders.set('X-Correlation-Id', correlationId);
    }

    if (idempotencyKey) {
        requestHeaders.set('Idempotency-Key', idempotencyKey);
    }

    let payload = body;
    if (body !== undefined && body !== null && !(body instanceof FormData) && typeof body !== 'string') {
        requestHeaders.set('Content-Type', 'application/json');
        payload = JSON.stringify(body);
    }

    const response = await fetch(url, {
        method,
        headers: requestHeaders,
        body: payload,
        credentials: 'same-origin',
        signal,
    });

    const contentType = response.headers.get('content-type') || '';
    const isJson = contentType.includes('application/json');
    const data = isJson ? await response.json().catch(() => ({})) : await response.text();

    if (!response.ok) {
        const envelope = isJson && typeof data === 'object' && data !== null ? data : {};
        throw new HttpEnvelopeError({
            status: response.status,
            message: envelope.message || response.statusText || 'Request failed.',
            errors: envelope.errors || {},
            code: envelope.code || 'core.server_error',
            correlationId: envelope.correlation_id || response.headers.get('X-Correlation-Id') || correlationId,
        });
    }

    return data;
}

export const http = {
    request,
    get: (url, options = {}) => request(url, { ...options, method: 'GET' }),
    post: (url, body, options = {}) => request(url, { ...options, method: 'POST', body }),
    put: (url, body, options = {}) => request(url, { ...options, method: 'PUT', body }),
    patch: (url, body, options = {}) => request(url, { ...options, method: 'PATCH', body }),
    delete: (url, options = {}) => request(url, { ...options, method: 'DELETE' }),
};

window.darsoraHttp = http;

export default http;
