<script setup>
import { ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'

const provider = ref('github')

const providers = [
  { key: 'github', label: 'GitHub' },
  { key: 'gitlab', label: 'GitLab' },
  { key: 'bitbucket', label: 'Bitbucket' },
]
</script>

<template>
  <section class="crud integrations-page">
    <header class="crud-header">
      <h2>Integrations</h2>
      <span class="spacer"></span>
      <RouterLink class="button ghost" to="/secrets"><AppIcon name="roles" size="16" /> Go to Secrets</RouterLink>
    </header>

    <p class="muted pad">
      Ensemble clones, pushes, opens and merges pull requests with a token stored as a <strong>secret</strong>.
      Create one token per client, with the smallest permissions that still let the agents finish a task.
      The token value is encrypted and never displayed again.
    </p>

    <p class="muted pad">
      <strong>Anonymous delivery still acts as the token owner:</strong> Git commits use neutral author/committer
      metadata, but pull requests and comments are authored by the account that owns the token. For anonymous
      sources, use a dedicated automation/bot account token; Ensemble does not spoof the provider identity.
    </p>

    <div class="integration-tabs pad">
      <button
        v-for="item in providers"
        :key="item.key"
        type="button"
        class="integration-tab"
        :class="{ active: provider === item.key }"
        @click="provider = item.key"
      >
        {{ item.label }}
      </button>
    </div>

    <article v-if="provider === 'github'" class="integration-panel">
      <h3>GitHub — fine-grained personal access token</h3>
      <ol class="integration-steps">
        <li>GitHub → <strong>Settings</strong> → <strong>Developer settings</strong> → <strong>Personal access tokens</strong> → <strong>Fine-grained tokens</strong> → <strong>Generate new token</strong>.</li>
        <li><strong>Resource owner</strong>: the account or organization that owns the repository.</li>
        <li><strong>Expiration</strong>: 90 days. <strong>Repository access</strong>: <em>Only select repositories</em> — never “All repositories”.</li>
        <li>Grant the repository permissions below, then generate and copy the token.</li>
      </ol>
      <table class="permission-table">
        <thead><tr><th>Permission</th><th>Level</th><th>Why</th></tr></thead>
        <tbody>
          <tr><td>Metadata</td><td>Read-only</td><td>Mandatory, added automatically</td></tr>
          <tr><td>Contents</td><td>Read and write</td><td>Clone, branches, commits, tags, revert, workflow files</td></tr>
          <tr><td>Pull requests</td><td>Read and write</td><td>Open, review, merge and close PRs</td></tr>
          <tr><td>Workflows</td><td>Read and write</td><td>Create or edit <code>.github/workflows</code> (without it GitHub blocks the push)</td></tr>
          <tr><td>Actions</td><td>Read and write</td><td>List, run and cancel workflows</td></tr>
          <tr><td>Secrets</td><td>Read and write</td><td>Write Actions secrets (values are never readable)</td></tr>
          <tr><td>Issues</td><td>Read and write</td><td>Only if the agents use GitHub issues</td></tr>
        </tbody>
      </table>
      <p class="muted small">
        Branch protection still applies: to merge on its own, the bot needs a ruleset bypass.
        For many repositories, a GitHub App is the production-grade replacement.
      </p>
      <a class="integration-link" href="https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/managing-your-personal-access-tokens" target="_blank" rel="noreferrer">
        GitHub docs: managing personal access tokens
      </a>
    </article>

    <article v-else-if="provider === 'gitlab'" class="integration-panel">
      <h3>GitLab — project access token</h3>
      <ol class="integration-steps">
        <li>Project → <strong>Settings</strong> → <strong>Access tokens</strong> → <strong>Add new token</strong>.</li>
        <li><strong>Role</strong>: <strong>Maintainer</strong> (needed for protected branches, merges and CI/CD variables).</li>
        <li><strong>Scopes</strong>: <code>api</code>, <code>read_repository</code>, <code>write_repository</code>.</li>
        <li><strong>Expiration</strong>: 90 days. Create and copy the token.</li>
      </ol>
      <p class="muted small">
        On GitLab.com, <em>project</em> access tokens require a Premium/Ultimate plan. On the free plan use a
        <strong>personal access token</strong> (User settings → Access tokens) with the same scopes, or a
        <em>group</em> access token.
      </p>
      <p class="muted small">
        Git over HTTPS accepts any non-empty username and the token as the password — Ensemble does this
        automatically, so only the token is required.
      </p>
      <a class="integration-link" href="https://docs.gitlab.com/user/project/settings/project_access_tokens/" target="_blank" rel="noreferrer">
        GitLab docs: project access tokens
      </a>
    </article>

    <article v-else class="integration-panel">
      <h3>Bitbucket Cloud — repository access token</h3>
      <ol class="integration-steps">
        <li>Repository → <strong>Settings</strong> → <strong>Access tokens</strong> → <strong>Create access token</strong>.</li>
        <li><strong>Scopes</strong>: <code>repository:write</code> and <code>pullrequest:write</code>. Add <code>pipeline:write</code> if the agents must manage Pipelines variables.</li>
        <li><strong>Expiry</strong>: 90 days. Create and copy the token.</li>
      </ol>
      <p class="muted small">
        Bitbucket authenticates Git over HTTPS with the username <code>x-token-auth</code> and the token as the
        password; Ensemble already uses that convention. Legacy app passwords are not recommended.
      </p>
      <a class="integration-link" href="https://developer.atlassian.com/cloud/bitbucket/rest/intro/#access-tokens" target="_blank" rel="noreferrer">
        Bitbucket docs: access tokens and scopes
      </a>
    </article>

    <article class="integration-panel">
      <h3>Finish the integration</h3>
      <ol class="integration-steps">
        <li>Create the secret in <RouterLink to="/secrets"><strong>Secrets</strong></RouterLink> using the token as the value.</li>
        <li>Add a <strong>Source</strong> in the sidebar: provider, repository URL, base branch and the credential you just created.</li>
        <li>Run <strong>Test connection</strong> in the source editor to validate the token before the first agent run.</li>
      </ol>
      <p class="muted small">
        Never paste a token into a task, comment or chat. Rotate it in the provider and update the secret in
        Ensemble; the repository reference does not change.
      </p>
    </article>
  </section>
</template>
