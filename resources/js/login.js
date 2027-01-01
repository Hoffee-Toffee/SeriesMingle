// Accounts from the Firebase version: the browser signs in there, and the server checks the signed proof it gets back.
import { initializeApp } from 'firebase/app';
import {
    browserPopupRedirectResolver, GoogleAuthProvider, initializeAuth, inMemoryPersistence, signInWithEmailAndPassword, signInWithPopup,
} from 'firebase/auth';

const settings = document.querySelector('[data-firebase]');

if (settings) {
    const auth = initializeAuth(initializeApp(JSON.parse(settings.dataset.firebase)), {
        persistence: inMemoryPersistence,
        popupRedirectResolver: browserPopupRedirectResolver,
    });
    const form = document.querySelector('form[data-login]');
    const google = document.querySelector('.google-sign-in');
    let busy = false;

    const showError = (message) => {
        let error = document.querySelector('.error-message');
        if (!error) {
            error = document.createElement('p');
            error.className = 'error-message';
            document.querySelector('#submit').before(error);
        }
        error.textContent = message;
    };

    const post = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=_token]').value },
            body: JSON.stringify(body),
        });
        if (response.status === 419) {
            location.reload();
        }
        return { ok: response.ok, status: response.status, url: response.url, data: await response.json().catch(() => ({})) };
    };

    const finish = async (credential, password) => {
        const result = await post(settings.dataset.url, { token: await credential.user.getIdToken(), password });
        if (result.ok) {
            location.assign(result.data.redirect);
        } else {
            showError(result.data.message ?? 'Something went wrong. Please try again.');
        }
    };

    const once = (action) => async (event) => {
        event.preventDefault();
        if (busy) {
            return;
        }
        busy = true;
        try {
            await action();
        } catch (error) {
            if (!['auth/popup-closed-by-user', 'auth/cancelled-popup-request'].includes(error.code)) {
                showError(error.code === 'auth/popup-blocked' ? 'Your browser blocked the Google window. Please allow it and try again.' : 'Something went wrong. Please try again.');
            }
        } finally {
            busy = false;
        }
    };

    google?.addEventListener('click', once(async () => finish(await signInWithPopup(auth, new GoogleAuthProvider()))));

    form?.addEventListener('submit', once(async () => {
        const email = form.email.value;
        const password = form.password.value;
        const result = await post(form.action, { email, password });

        if (result.ok) {
            location.assign(result.url);
            return;
        }

        // Not an account here (yet): it may be one from the Firebase version
        let credential = null;
        if (result.status === 422) {
            credential = await signInWithEmailAndPassword(auth, email, password).catch(() => null);
        }
        if (credential) {
            await finish(credential, password);
        } else {
            showError(result.data.message ?? 'Something went wrong. Please try again.');
        }
    }));
}
