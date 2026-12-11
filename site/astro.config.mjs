// Feriae's site: a landing page (src/pages/index.astro) and Starlight docs.
// Published to GitHub Pages at https://bmx269.github.io/Feriae/ by
// .github/workflows/site.yml. Screenshots and charts are copied in from the
// plugin repo by scripts/copy-assets.mjs, so they are never duplicated in git.
import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';

export default defineConfig( {
	site: 'https://bmx269.github.io',
	base: '/Feriae',
	trailingSlash: 'always',
	integrations: [
		starlight( {
			title: 'Feriae',
			description:
				'Open-source events for WordPress: calendar, RSVP, and tickets, with no upsells.',
			logo: { src: './src/assets/mark.svg' },
			favicon: '/favicon.svg',
			components: {
				// Same red bar, brand and links as the landing page.
				Header: './src/components/DocsHeader.astro',
			},
			social: [
				{
					icon: 'github',
					label: 'GitHub',
					href: 'https://github.com/bmx269/Feriae',
				},
			],
			editLink: {
				baseUrl: 'https://github.com/bmx269/Feriae/edit/main/site/',
			},
			customCss: [
				'@fontsource-variable/inter',
				'@fontsource-variable/fraunces',
				'./src/styles/docs.css',
			],
			sidebar: [
				{ label: 'Getting started', items: [ { autogenerate: { directory: 'docs/getting-started' } } ] },
				{ label: 'Calendar and display', items: [ { autogenerate: { directory: 'docs/calendar' } } ] },
				{ label: 'Events', items: [ { autogenerate: { directory: 'docs/events' } } ] },
				{ label: 'RSVP and tickets', items: [ { autogenerate: { directory: 'docs/registration' } } ] },
				{ label: 'Moving to Feriae', items: [ { label: 'Feriae Migrate', link: '/migrate/' }, { autogenerate: { directory: 'docs/migrate' } } ] },
				{ label: 'Developers', collapsed: true, items: [ { autogenerate: { directory: 'docs/developers' } } ] },
				{ label: 'Performance', link: '/performance/' },
				{ label: 'Security', link: '/security/' },
				{ label: 'Support and contributing', link: '/docs/support/' },
			],
		} ),
	],
} );
