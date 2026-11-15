let credential = null;

export function captureRecoveryLink() {
    if (typeof window === 'undefined' || !['/reset-password', '/invitation'].includes(window.location.pathname)) {
        return;
    }
    const fragment = new URLSearchParams(window.location.hash.slice(1));
    credential = { email: fragment.get('email') ?? '', token: fragment.get('token') ?? '' };
    window.history.replaceState(window.history.state, '', window.location.pathname);
}

export function takeRecoveryLink() {
    const value = credential ?? { email: '', token: '' };
    credential = null;
    return value;
}
