import Route from '@ember/routing/route';
import removeBootLoader from '../utils/remove-boot-loader';

export default class ShowcaseRoute extends Route {
    afterModel() {
        removeBootLoader();
    }
}
