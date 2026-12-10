import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';

export default class ConsoleAdminRoute extends Route {
    @service currentUser;
    @service notifications;
    @service router;
    @service sidebar;

    activate() {
        this.sidebar.enable();
        this.sidebar.show();
    }

    beforeModel() {
        if (!this.currentUser.isAdmin) {
            return this.router.transitionTo('console').then(() => {
                this.notifications.error('You do not have authorization to access admin!');
            });
        }
    }
}
