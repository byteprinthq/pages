import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import Nav, { SignInLinks } from './Nav';

export default definePterodactylExtension({
    setup({ slots, screens }) {
        slots.register('nav.items.before', Nav);
        // The sign-up form of the extension Sign-up stands on the sign-in page, so it has these links too.
        for (const page of ['login', 'password', 'passwordReset', 'checkpoint'] as const) slots.register(`auth.${page}.after`, SignInLinks);
        screens.register('admin', () => import('./admin/List'));
        screens.register('entry', () => import('./admin/Editor'));
    },
});
