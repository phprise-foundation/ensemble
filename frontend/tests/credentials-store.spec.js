import { beforeEach, describe, expect, it, vi } from 'vitest'
import { normalizeCredential } from '../src/lib/credentials.js'

const client = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  token: () => 'token',
  setToken: vi.fn(),
  request: (...args) => client.request(...args),
}))

vi.mock('../src/store/session.js', () => ({ session: { workspaceId: 'w1' } }))

import { boardStore } from '../src/store/board.js'

const metadata = (id, scopeType, scopeId) => ({
  id,
  name: `${scopeType}-token`,
  scopeType,
  scopeId,
  scope: { type: scopeType, ownerId: scopeId },
  createdAt: '2026-12-18T10:00:00+00:00',
  updatedAt: '2026-12-18T11:00:00+00:00',
})

beforeEach(() => {
  client.request.mockReset()
  boardStore.state.sources = []
  boardStore.state.secrets = []
  boardStore.state.sourceCredentials = {}
  boardStore.state.issueCredentials = {}
})

describe('credential metadata normalization', () => {
  it('keeps only metadata fields and never stores a value or ciphertext', () => {
    const normalized = normalizeCredential({
      ...metadata('cred-1', 'issue', 'KAN-1'),
      value: 'plain-secret',
      ciphertext: 'encrypted-secret',
    })

    expect(normalized).toMatchObject({
      id: 'cred-1',
      name: 'issue-token',
      scopeType: 'issue',
      scopeId: 'KAN-1',
      updatedAt: '2026-12-18T11:00:00+00:00',
    })
    expect(JSON.stringify(normalized)).not.toContain('plain-secret')
    expect(JSON.stringify(normalized)).not.toContain('encrypted-secret')
    expect(normalized).not.toHaveProperty('value')
    expect(normalized).not.toHaveProperty('ciphertext')
  })
})

describe('scoped credential store actions', () => {
  it('loads, creates, rotates and deletes issue credentials under the issue key', async () => {
    client.request.mockImplementation(async (method, path) => {
      if (method === 'GET' && path === '/api/workspaces/w1/issues/KAN-1/credentials') {
        return { credentials: [metadata('cred-1', 'issue', 'KAN-1')] }
      }
      if (method === 'POST' && path === '/api/workspaces/w1/issues/KAN-1/credentials') {
        return { credential: { ...metadata('cred-2', 'issue', 'KAN-1'), value: 'super-secret-value' } }
      }
      if (method === 'PATCH' && path === '/api/workspaces/w1/issues/KAN-1/credentials/cred-2') {
        return { credential: metadata('cred-2', 'issue', 'KAN-1') }
      }
      if (method === 'DELETE' && path === '/api/workspaces/w1/issues/KAN-1/credentials/cred-2') {
        return { deleted: true }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    await boardStore.loadIssueCredentials('KAN-1')
    await boardStore.createIssueCredential('KAN-1', { name: 'new-token', value: 'super-secret-value' })
    await boardStore.rotateIssueCredential('KAN-1', { id: 'cred-2', value: 'rotated-value' })
    await boardStore.deleteIssueCredential('KAN-1', 'cred-2')

    expect(client.request).toHaveBeenCalledWith('POST', '/api/workspaces/w1/issues/KAN-1/credentials', {
      name: 'new-token',
      value: 'super-secret-value',
    })
    expect(client.request).toHaveBeenCalledWith('PATCH', '/api/workspaces/w1/issues/KAN-1/credentials/cred-2', {
      value: 'rotated-value',
    })
    expect(boardStore.state.issueCredentials['KAN-1']).toHaveLength(1)
    expect(boardStore.state.issueCredentials['KAN-1'][0].id).toBe('cred-1')
    expect(JSON.stringify(boardStore.state.issueCredentials)).not.toContain('super-secret-value')
  })

  it('loads, creates, rotates and deletes source credentials under the repository id', async () => {
    client.request.mockImplementation(async (method, path) => {
      if (method === 'GET' && path === '/api/workspaces/w1/repositories/repo-1/credentials') {
        return { credentials: [metadata('cred-1', 'source', 'repo-1')] }
      }
      if (method === 'POST' && path === '/api/workspaces/w1/repositories/repo-1/credentials') {
        return { credential: metadata('cred-2', 'source', 'repo-1') }
      }
      if (method === 'PATCH' && path === '/api/workspaces/w1/repositories/repo-1/credentials/cred-2') {
        return { credential: metadata('cred-2', 'source', 'repo-1') }
      }
      if (method === 'DELETE' && path === '/api/workspaces/w1/repositories/repo-1/credentials/cred-2') {
        return { deleted: true }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    await boardStore.loadSourceCredentials('repo-1')
    await boardStore.createSourceCredential('repo-1', { name: 'deploy-key', value: 'source-secret' })
    await boardStore.rotateSourceCredential('repo-1', { id: 'cred-2', value: 'rotated-secret' })
    await boardStore.deleteSourceCredential('repo-1', 'cred-2')

    expect(boardStore.state.sourceCredentials['repo-1']).toHaveLength(1)
    expect(JSON.stringify(boardStore.state.sourceCredentials)).not.toContain('source-secret')
    expect(client.request).toHaveBeenCalledWith('DELETE', '/api/workspaces/w1/repositories/repo-1/credentials/cred-2')
  })

  it('creates a source and its credentials in one atomic request', async () => {
    client.request.mockResolvedValue({
      repository: {
        id: 'repo-1',
        workspaceId: 'w1',
        name: 'Private repo',
        provider: 'github',
        url: 'https://github.com/acme/private.git',
        baseBranch: 'main',
        secretId: null,
      },
      credentials: [{ ...metadata('cred-1', 'source', 'repo-1'), value: 'source-secret' }],
    })

    const repository = await boardStore.saveEntity('sources', {
      id: '',
      name: 'Private repo',
      provider: 'github',
      url: 'https://github.com/acme/private.git',
      baseBranch: 'main',
      workspaceId: 'w1',
      secretId: '',
      credentials: [{ name: 'deploy-key', value: 'source-secret' }],
    })

    expect(client.request).toHaveBeenCalledTimes(1)
    expect(client.request).toHaveBeenCalledWith('POST', '/api/workspaces/w1/repositories', {
      name: 'Private repo',
      provider: 'github',
      url: 'https://github.com/acme/private.git',
      baseBranch: 'main',
      secretId: '',
      credentials: [{ name: 'deploy-key', value: 'source-secret' }],
    })
    expect(repository.id).toBe('repo-1')
    expect(boardStore.state.sources).toHaveLength(1)
    expect(boardStore.state.sourceCredentials['repo-1']).toHaveLength(1)
    expect(JSON.stringify(boardStore.state.sourceCredentials)).not.toContain('source-secret')
  })

  it('leaves no source or credential in local state when source creation fails', async () => {
    client.request.mockRejectedValue(new Error('rejected source-secret'))

    await expect(
      boardStore.saveEntity('sources', {
        id: '',
        name: 'Broken repo',
        provider: 'github',
        url: 'https://github.com/acme/broken.git',
        baseBranch: 'main',
        workspaceId: 'w1',
        secretId: '',
        credentials: [{ name: 'deploy-key', value: 'source-secret' }],
      }),
    ).rejects.toThrow('rejected ••••••')

    expect(boardStore.state.sources).toHaveLength(0)
    expect(boardStore.state.sourceCredentials).toEqual({})
  })

  it('redacts submitted values from credential errors', async () => {
    client.request.mockRejectedValue(new Error('invalid secret-value-123'))

    await expect(
      boardStore.createIssueCredential('KAN-1', { name: 'token', value: 'secret-value-123' }),
    ).rejects.toThrow('invalid ••••••')
    expect(boardStore.state.issueCredentials['KAN-1']).toBeUndefined()
  })
})
