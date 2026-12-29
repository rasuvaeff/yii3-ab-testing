# Upgrade guide

## 2.x → 3.0

3.0 is new code on `rasuvaeff/ab-testing` and `rasuvaeff/ab-testing-web`; nothing of
2.x is left in the namespace `Rasuvaeff\Yii3AbTesting`. Remove
`rasuvaeff/yii3-ab-testing-web` and `rasuvaeff/yii3-ab-testing-clickhouse` (their
place is taken by `rasuvaeff/ab-testing-web`, installed with this package, and
`rasuvaeff/ab-testing-clickhouse`), rewrite the params by the README, bind
`ExperimentProvider`, and replace the cookie and sticky middleware with one
`AbTestingMiddleware`. The draw is another one and the events have another shape: end
the running experiments first, and start new ones after the upgrade. Results of 2.x
stay in their old tables and are not read by the new report.

An application that needs none of this stays on `^2`.
