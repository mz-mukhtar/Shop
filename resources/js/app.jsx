import '../css/app.css';
import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import { captureRecoveryLink } from './recoveryLink';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

captureRecoveryLink();

const configuredName = import.meta.env.VITE_APP_NAME;
const appName = configuredName && configuredName !== 'Laravel' ? configuredName : 'EthioNext Shop';

createInertiaApp({
    title: (title) => (title && title !== appName ? `${title} - ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
