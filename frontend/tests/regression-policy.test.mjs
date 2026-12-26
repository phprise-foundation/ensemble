import assert from 'node:assert/strict'
import test from 'node:test'
import { findMissingRegressionTests } from '../scripts/check-regression-tests.mjs'

test('requires a backend regression test when backend source changes', () => {
  const missing = findMissingRegressionTests(['src/Domain/Kanban/TransitionActor.php'])

  assert.equal(missing.length, 1)
  assert.equal(missing[0].area, 'backend')
})

test('accepts backend source with an integration test', () => {
  const missing = findMissingRegressionTests([
    'src/Interface/Http/Kanban/SnapshotController.php',
    'tests/Integration/Http/SnapshotApiTest.php',
  ])

  assert.deepEqual(missing, [])
})

test('requires an integration test when a migration changes', () => {
  const missing = findMissingRegressionTests([
    'src/Infrastructure/Persistence/Doctrine/ReworkWorkflowMigration.php',
    'tests/Unit/Domain/Kanban/TransitionActorTest.php',
  ])

  assert.equal(missing.length, 1)
  assert.equal(missing[0].area, 'migration')
})

test('accepts a migration with an integration test', () => {
  const missing = findMissingRegressionTests([
    'src/Infrastructure/Persistence/Doctrine/ReworkWorkflowMigration.php',
    'tests/Integration/Persistence/ReworkWorkflowMigrationTest.php',
  ])

  assert.deepEqual(missing, [])
})

test('requires a frontend test when frontend source changes', () => {
  const missing = findMissingRegressionTests(['frontend/src/store/board.js'])

  assert.equal(missing.length, 1)
  assert.equal(missing[0].area, 'frontend')
})

test('accepts a frontend flow test for frontend source changes', () => {
  const missing = findMissingRegressionTests([
    'frontend/src/store/board.js',
    'frontend/cypress/e2e/app.cy.js',
  ])

  assert.deepEqual(missing, [])
})

test('ignores changes without user-facing source files', () => {
  const missing = findMissingRegressionTests(['docs/STATE.md', 'frontend/package.json'])

  assert.deepEqual(missing, [])
})
