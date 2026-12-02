import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
    scenarios: {
        scalability_500: {
            executor: 'shared-iterations',
            vus: 20,
            iterations: 500,
            maxDuration: '2m',
        },
    },

    summaryTrendStats: [
        'avg',
        'min',
        'med',
        'max',
        'p(90)',
        'p(95)',
        'p(99)',
    ],

    thresholds: {
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
    },
};

export default function () {

    const response = http.get(
        'http://nginx/api/v1/products?per_page=1',
        {
            timeout: '15s',
            tags: {
                test: 'scalability_500',
            },
        }
    );

    check(response, {
        'GET products through Nginx returns 200': (r) => r.status === 200,
    });

    // نترك وقتاً كافياً لإيقاف إحدى النسخ أثناء الاختبار.
    sleep(0.5);
}
