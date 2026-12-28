import { readFileSync } from 'node:fs';

// Read milliseconds from a QA run on stdin. Missing observations cannot pass.
const run = JSON.parse(readFileSync(0, 'utf8'));
const budgets = [
    ['PT-04', 'customerVisibleMs', 3000, 1],
    ['PT-05', 'inventoryLighthouseTbtMs', 300, 3],
    ['PT-06', 'dropOffSaveMs', 2000, 1],
    ['PT-07', 'paidSaveMs', 1000, 10],
];

for (const [id, metric, limit, count] of budgets) {
    const values = run[metric];
    if (!Array.isArray(values) || values.length !== count ||
        !values.every(value => Number.isFinite(value) && value >= 0) ||
        (id === 'PT-07' && (!Array.isArray(run.paidOrderIds) ||
            run.paidOrderIds.length !== count || !run.paidOrderIds.every(value => Number.isInteger(value) && value > 0) ||
            new Set(run.paidOrderIds).size !== count))) {
        console.error(id, 'BLOCKED', metric, 'requires', count, 'valid observations');
        process.exitCode = 1;
        continue;
    }
    const measured = id === 'PT-05' ? [...values].sort((a, b) => a - b)[1]
        : values.reduce((sum, value) => sum + value, 0) / count;
    console.log(id, measured <= limit ? 'PASS' : 'FAIL', metric, measured.toFixed(1), 'ms /', limit, 'ms');
    if (measured > limit) process.exitCode = 1;
}
