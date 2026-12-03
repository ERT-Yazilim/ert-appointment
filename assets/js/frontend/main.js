/**
 * ERT Appointment — Frontend Booking Widget
 * Vue 3 Composition API + Pinia stores
 *
 * Entry point. Mounts the booking app and customer appointment manager
 * on their respective DOM elements injected by shortcodes.
 */

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import BookingApp from './components/BookingApp.vue';
import MyAppointmentsApp from './components/MyAppointmentsApp.vue';

// ── Booking widget ─────────────────────────────────────────────────────────
const bookingEls = document.querySelectorAll('.erta-booking-host');
if (bookingEls.length) {
    const asBool = (value) => value === '1' || value === 'true';

    bookingEls.forEach((bookingEl, index) => {
        if (bookingEl.dataset.ertaMounted === '1') {
            return;
        }

        const props = {
            preselectedDepartment: bookingEl.dataset.department || null,
            preselectedProvider:   bookingEl.dataset.provider   ? Number(bookingEl.dataset.provider) : null,
            formOverrideId:        bookingEl.dataset.form       ? Number(bookingEl.dataset.form) : null,
            bookingMode:           bookingEl.dataset.bookingMode || null,
            generalBooking:        asBool(bookingEl.dataset.generalBooking),
            lockDepartment:        asBool(bookingEl.dataset.lockDepartment),
            lockProvider:          asBool(bookingEl.dataset.lockProvider),
        };

        try {
            const pinia = createPinia();
            const app = createApp(BookingApp, props);
            app.use(pinia);
            app.mount(bookingEl);
            bookingEl.dataset.ertaMounted = '1';
        } catch (error) {
            // Mount error handling
        }
    });
}

// ── Customer appointments manager ─────────────────────────────────────────
const myApptEls = document.querySelectorAll('.erta-my-appointments-host');
if (myApptEls.length) {
    myApptEls.forEach((myApptEl, index) => {
        if (myApptEl.dataset.ertaMounted === '1') {
            return;
        }

        const props = {
            userId: Number(myApptEl.dataset.userId || 0),
            // Signed manage link (?erta_appointment=&erta_token=) from an email.
            appointmentId: Number(myApptEl.dataset.appointmentId || 0),
            token: myApptEl.dataset.token || '',
        };

        try {
            const pinia = createPinia();
            const app = createApp(MyAppointmentsApp, props);
            app.use(pinia);
            app.mount(myApptEl);
            myApptEl.dataset.ertaMounted = '1';
        } catch (error) {
            // Mount error handling
        }
    });
}
