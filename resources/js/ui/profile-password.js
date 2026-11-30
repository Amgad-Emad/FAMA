/**
 * The Password card on Edit profile. A Google-only talent SETS a password
 * (new + confirm); a talent who has one CHANGES it (current + new + confirm).
 * Saves on its own (PUT /talent/profile/password) — never part of the profile
 * draft or the save bar. Google sign-in is untouched either way.
 */
import { put, ApiError } from '../http';
import { toast } from './profile-helpers';

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.data('talentPassword', ({ hasPassword = false } = {}) => ({
        hasPassword,
        current: '',
        password: '',
        confirm: '',
        errors: {},
        saving: false,

        /** Send the form; on success the card switches to "Change password" and clears. */
        async save() {
            if (this.saving) return;
            this.saving = true;
            this.errors = {};
            const body = { password: this.password, password_confirmation: this.confirm };
            if (this.hasPassword) body.current_password = this.current;
            try {
                const res = await put('/talent/profile/password', body);
                this.hasPassword = true;
                this.current = this.password = this.confirm = '';
                toast(res.message);
            } catch (e) {
                if (e instanceof ApiError && e.errors) this.errors = e.errors;
                else toast(e.message);
            } finally {
                this.saving = false;
            }
        },
    }));
});
