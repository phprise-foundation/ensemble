#!/usr/bin/env node
import { execFileSync } from 'node:child_process'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const BACKEND_SOURCE = /^src\//
const BACKEND_MIGRATION = /^src\/Infrastructure\/Persistence\/Doctrine\/.*Migration\.php$/
const BACKEND_TEST = /^tests\/(?:Unit|Integration)\//
const BACKEND_INTEGRATION_TEST = /^tests\/Integration\//
const FRONTEND_SOURCE = /^frontend\/src\//
const FRONTEND_TEST = /^(?:frontend\/(?:cypress\/e2e|prod-smoke|tests))\//

export function findMissingRegressionTests(changedFiles) {
  const missing = []
  const backendChanges = changedFiles.filter((file) => BACKEND_SOURCE.test(file))
  const backendTests = changedFiles.filter((file) => BACKEND_TEST.test(file))
  const migrations = changedFiles.filter((file) => BACKEND_MIGRATION.test(file))
  const integrationTests = changedFiles.filter((file) => BACKEND_INTEGRATION_TEST.test(file))
  const frontendChanges = changedFiles.filter((file) => FRONTEND_SOURCE.test(file))
  const frontendTests = changedFiles.filter((file) => FRONTEND_TEST.test(file))

  if (backendChanges.length > 0 && backendTests.length === 0) {
    missing.push({
      area: 'backend',
      files: backendChanges,
      expected: 'tests/Unit ou tests/Integration',
    })
  }
  if (migrations.length > 0 && integrationTests.length === 0) {
    missing.push({
      area: 'migration',
      files: migrations,
      expected: 'tests/Integration',
    })
  }
  if (frontendChanges.length > 0 && frontendTests.length === 0) {
    missing.push({
      area: 'frontend',
      files: frontendChanges,
      expected: 'frontend/cypress/e2e, frontend/prod-smoke ou frontend/tests',
    })
  }

  return missing
}

function run() {
  const base = process.env.BASE_SHA
  const head = process.env.HEAD_SHA
  if (!base || !head) {
    console.error('BASE_SHA and HEAD_SHA are required')
    process.exit(2)
  }
  const changedFiles = execFileSync(
    'git',
    ['diff', '--name-only', '--diff-filter=ACMR', `${base}...${head}`],
    { encoding: 'utf8' },
  ).split('\n').map((line) => line.trim()).filter(Boolean)
  const missing = findMissingRegressionTests(changedFiles)
  if (missing.length === 0) {
    console.log(`Regression policy OK (${changedFiles.length} changed files).`)
    return
  }
  console.error('Regression test required for changed user-facing flow:')
  for (const item of missing) {
    console.error(`- ${item.area}: add or update a test under ${item.expected}`)
    for (const file of item.files) {
      console.error(`    ${file}`)
    }
  }
  console.error('See docs/REGRESSION_TESTING.md. Use label no-user-flow-change only when no user flow changed.')
  process.exit(1)
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  run()
}
