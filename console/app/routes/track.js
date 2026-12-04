import Route from '@ember/routing/route';

export default class TrackRoute extends Route {
    model(params) {
        return params.tracking_code;
    }
}
