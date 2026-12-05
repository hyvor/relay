import adapter from '@sveltejs/adapter-static';
import { vitePreprocess } from '@sveltejs/vite-plugin-svelte';
import { markdownPlugin } from '@hyvor/design/dev';
import { sveltekit } from '@sveltejs/kit/vite';
import { defineConfig } from 'vite';

export default defineConfig({
	plugins: [
		sveltekit({
			extensions: ['.svelte', '.md'],
			// Consult https://svelte.dev/docs/kit/integrations
			// for more information about preprocessors
			preprocess: [vitePreprocess(), markdownPlugin()],
			compilerOptions: { experimental: { async: true } },
			// adapter-auto only supports some environments, see https://svelte.dev/docs/kit/adapter-auto for a list.
			// If your environment is not supported, or you settled on a specific environment, switch out the adapter.
			// See https://svelte.dev/docs/kit/adapters for more information about adapters.
			adapter: adapter({ fallback: 'fallback.html' })
		})
	],
	server: {
		port: 80,
		host: '0.0.0.0',
		allowedHosts: true,
		fs: {
			strict: false
		}
	},

	resolve: {
		// docs are kept in the repo root, and synced to hyvor/marketing
		alias: { $docs: new URL('../docs', import.meta.url).pathname },
		// ../docs (outside this directory) imports these
		dedupe: ['@hyvor/design', '@hyvor/icons']
	}
});
