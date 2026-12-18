/**
 * Draws the README's performance charts as SVG, one light and one dark file
 * per site, from the medians recorded on 2026-11-27 (see README "Performance").
 *
 *   node dev/bench/charts.mjs
 *
 * Writes docs/performance/*.svg. Edit SITES below after a new benchmark run.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const OUT = join(
	dirname( fileURLToPath( import.meta.url ) ),
	'../../docs/performance'
);

// For Feriae's attendee and order screens, the page and its first REST
// request are added together, so both sides count everything the screen needs.
const SITES = {
	'site-a': {
		title: 'Site A: calendar plugin with Pro add-ons vs Feriae',
		rival: 'Previous plugin',
		pages: [ 'Month', 'Next month', 'List', 'Filter', 'Single', 'iCal' ],
		metrics: [
			{
				name: 'Queries',
				unit: '',
				rival: [ 226, 214, 228, 242, 194, 66 ],
				feriae: [ 161, 161, 161, 161, 164, 53 ],
			},
			{
				name: 'DB time',
				unit: ' ms',
				rival: [ 32.5, 29.8, 31.6, 32.0, 24.5, 9.3 ],
				feriae: [ 23.1, 23.4, 23.6, 22.5, 22.9, 8.0 ],
			},
			{
				name: 'Peak memory',
				unit: ' MB',
				rival: [ 24.6, 24.1, 24.9, 24.4, 22.2, 19.1 ],
				feriae: [ 16.7, 16.7, 16.7, 16.7, 16.8, 14.3 ],
			},
		],
	},
	'site-b': {
		title: 'Site B: registration plugin vs Feriae',
		rival: 'Previous plugin',
		pages: [ 'Event page', 'Events list', 'Attendees', 'Orders' ],
		metrics: [
			{
				name: 'Queries',
				unit: '',
				rival: [ 463, 512, 639, 411 ],
				feriae: [ 372, 331, 458, 441 ],
			},
			{
				name: 'DB time',
				unit: ' ms',
				rival: [ 107.9, 113.6, 169.6, 144.2 ],
				feriae: [ 89.1, 54.0, 73.1, 67.6 ],
			},
			{
				name: 'Peak memory',
				unit: ' MB',
				rival: [ 46.8, 44.9, 45.5, 42.9 ],
				feriae: [ 42.1, 40.0, 39.2, 39.2 ],
			},
		],
	},
};

// Categorical slots 1 (blue) and 2 (orange) of the dataviz reference palette.
const THEMES = {
	light: {
		surface: '#ffffff',
		text: '#191919',
		muted: '#666666',
		grid: '#e4e4e4',
		axis: '#b0b0b0',
		feriae: '#257de0',
		rival: '#f47230',
	},
	dark: {
		surface: '#0d1117',
		text: '#efefef',
		muted: '#9c9c9c',
		grid: '#2a2f36',
		axis: '#4a5058',
		feriae: '#338ced',
		rival: '#e76624',
	},
};

const W = 960;
const PANEL_W = 290;
const GAP = 25;
const LEFT = 25;
const TOP = 96;
const PLOT_H = 190;
const H = TOP + PLOT_H + 72;

const esc = ( s ) =>
	String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' );
const fmt = ( v ) => ( Number.isInteger( v ) ? String( v ) : v.toFixed( 1 ) );

/**
 * A round axis maximum and step, starting at zero so the gap isn't exaggerated.
 *
 * @param {number} max Largest value plotted.
 */
function scale( max ) {
	const raw = max / 4;
	const mag = 10 ** Math.floor( Math.log10( raw ) );
	const step = [ 1, 2, 2.5, 5, 10 ]
		.map( ( m ) => m * mag )
		.find( ( s ) => s >= raw );
	return { step, top: Math.ceil( max / step ) * step };
}

function panel( metric, pages, x0, t ) {
	const plotL = x0 + 38;
	const plotW = PANEL_W - 48;
	const { step, top } = scale(
		Math.max( ...metric.rival, ...metric.feriae )
	);
	const y = ( v ) => TOP + PLOT_H - ( v / top ) * PLOT_H;
	// Inset the first and last points so their labels don't crowd the axis.
	const pad = plotW / pages.length / 2;
	const x = ( i ) =>
		plotL +
		pad +
		( pages.length === 1
			? 0
			: ( i / ( pages.length - 1 ) ) * ( plotW - 2 * pad ) );
	const out = [];

	out.push(
		`<text x="${ x0 }" y="${ TOP - 22 }" fill="${
			t.text
		}" font-size="14" font-weight="600">${ esc( metric.name ) }${
			metric.unit
				? `<tspan fill="${
						t.muted
				  }" font-weight="400"> (${ metric.unit.trim() })</tspan>`
				: ''
		}</text>`
	);
	for ( let v = 0; v <= top + 1e-9; v += step ) {
		const yy = y( v ).toFixed( 1 );
		out.push(
			`<line x1="${ plotL }" x2="${
				plotL + plotW
			}" y1="${ yy }" y2="${ yy }" stroke="${
				v === 0 ? t.axis : t.grid
			}" stroke-width="1"/>`
		);
		out.push(
			`<text x="${
				plotL - 6
			}" y="${ yy }" dy="4" text-anchor="end" fill="${
				t.muted
			}" font-size="11">${ fmt( v ) }</text>`
		);
	}
	pages.forEach( ( p, i ) => {
		// Two-word labels wrap so six pages fit a panel.
		const lines = p
			.split( ' ' )
			.map(
				( w, n ) =>
					`<tspan x="${ x( i ).toFixed( 1 ) }" dy="${
						n ? 13 : 0
					}">${ esc( w ) }</tspan>`
			);
		out.push(
			`<text y="${ TOP + PLOT_H + 18 }" text-anchor="middle" fill="${
				t.muted
			}" font-size="11">${ lines.join( '' ) }</text>`
		);
	} );

	for ( const [ key, color ] of [
		[ 'rival', t.rival ],
		[ 'feriae', t.feriae ],
	] ) {
		const pts = metric[ key ].map(
			( v, i ) => `${ x( i ).toFixed( 1 ) },${ y( v ).toFixed( 1 ) }`
		);
		out.push(
			`<polyline points="${ pts.join(
				' '
			) }" fill="none" stroke="${ color }" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>`
		);
		metric[ key ].forEach( ( v, i ) => {
			out.push(
				`<circle cx="${ x( i ).toFixed( 1 ) }" cy="${ y( v ).toFixed(
					1
				) }" r="4" fill="${ color }" stroke="${
					t.surface
				}" stroke-width="2"><title>${ esc( pages[ i ] ) }: ${ fmt(
					v
				) }${ metric.unit }</title></circle>`
			);
		} );
	}

	// One summary under each panel instead of a number on every point.
	const sum = ( a ) => a.reduce( ( s, v ) => s + v, 0 );
	const cut = Math.round(
		( 1 - sum( metric.feriae ) / sum( metric.rival ) ) * 100
	);
	out.push(
		`<text x="${ plotL + plotW / 2 }" y="${
			TOP + PLOT_H + 56
		}" text-anchor="middle" fill="${
			t.text
		}" font-size="12">Feriae: ${ cut }% less across these pages</text>`
	);
	return out.join( '\n' );
}

function chart( site, t ) {
	const legend = ( x, color, label ) =>
		`<line x1="${ x }" x2="${
			x + 22
		}" y1="44" y2="44" stroke="${ color }" stroke-width="2"/><circle cx="${
			x + 11
		}" cy="44" r="4" fill="${ color }" stroke="${
			t.surface
		}" stroke-width="2"/><text x="${ x + 30 }" y="48" fill="${
			t.text
		}" font-size="13">${ esc( label ) }</text>`;
	const panels = site.metrics.map( ( m, i ) =>
		panel( m, site.pages, LEFT + i * ( PANEL_W + GAP ), t )
	);
	return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${ W } ${ H }" width="${ W }" height="${ H }" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Helvetica, Arial, sans-serif" role="img" aria-labelledby="t">
<title id="t">${ esc( site.title ) }. Lower is better.</title>
<rect width="100%" height="100%" fill="${ t.surface }" rx="6"/>
<text x="${ LEFT }" y="24" fill="${
		t.text
	}" font-size="16" font-weight="600">${ esc( site.title ) }<tspan fill="${
		t.muted
	}" font-weight="400" font-size="13">  ·  lower is better</tspan></text>
${ legend( LEFT, t.feriae, 'Feriae' ) }
${ legend( LEFT + 90, t.rival, site.rival ) }
${ panels.join( '\n' ) }
</svg>
`;
}

mkdirSync( OUT, { recursive: true } );
for ( const [ id, site ] of Object.entries( SITES ) ) {
	for ( const [ mode, theme ] of Object.entries( THEMES ) ) {
		writeFileSync(
			join( OUT, `${ id }-${ mode }.svg` ),
			chart( site, theme )
		);
	}
}
// eslint-disable-next-line no-console -- CLI output.
console.log( `Wrote ${ Object.keys( SITES ).length * 2 } charts to ${ OUT }` );
