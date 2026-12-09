import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { router as appRouter } from '../src/router.js'

describe('issue route', () => {
  it('resolves the stable issue address before the catch-all route', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: appRouter.options.routes })

    await router.push('/issues/KANB-2')

    expect(router.currentRoute.value.name).toBe('issue')
    expect(router.currentRoute.value.params.issueId).toBe('KANB-2')
    expect(router.currentRoute.value.meta).toMatchObject({ title: 'Issue', feature: 'board' })

    const paths = appRouter.options.routes.map((route) => route.path)
    expect(paths.indexOf('/issues/:issueId')).toBeLessThan(
      paths.findIndex((path) => path.includes('pathMatch')),
    )
  })
})
