import Route from '@ember/routing/route';

export default class PodRoute extends Route {
    model(params) {
        return params.pod_token;
    }
}
