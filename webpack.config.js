/**
 * Extends the @wordpress/scripts config with the non-block entries (editor
 * sidebar, block bindings source, admin app), which are not discovered from
 * block.json files. Also writes the licences of the libraries compiled into
 * the bundles, which have to travel with them.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const [
	scriptConfig,
	moduleConfig,
] = require( '@wordpress/scripts/config/webpack.config' );

/**
 * Lists every npm package in the bundles with its licence text.
 */
class LicensesPlugin {
	/**
	 * @param {string} file Output file name.
	 */
	constructor( file ) {
		this.file = file;
	}

	apply( compiler ) {
		const { Compilation, sources } = compiler.webpack;
		const name = 'LicensesPlugin';
		compiler.hooks.thisCompilation.tap( name, ( compilation ) =>
			compilation.hooks.processAssets.tap(
				{ name, stage: Compilation.PROCESS_ASSETS_STAGE_ADDITIONAL },
				() => {
					const text = this.text( compilation.modules );
					if ( text ) {
						compilation.emitAsset(
							this.file,
							new sources.RawSource( text )
						);
					}
				}
			)
		);
	}

	text( modules ) {
		const packages = new Map();
		const visit = ( module ) => {
			// Several modules joined into one keep their parts here.
			( module.modules || [] ).forEach( visit );
			const [ dir ] =
				module
					.nameForCondition?.()
					?.match(
						/^.*[\\/]node_modules[\\/](?:@[^\\/]+[\\/])?[^\\/]+/
					) || [];
			if ( ! dir || packages.has( dir ) ) {
				return;
			}
			const info = JSON.parse(
				fs.readFileSync( path.join( dir, 'package.json' ), 'utf8' )
			);
			// WordPress's own packages share this plugin's licence: named only.
			if ( /^GPL-2\.0/.test( info.license ) ) {
				packages.set(
					dir,
					`${ info.name } ${ info.version } (${ info.license }, as this plugin)`
				);
				return;
			}
			const file = fs
				.readdirSync( dir )
				.find( ( entry ) => /^licen[cs]e/i.test( entry ) );
			packages.set(
				dir,
				[
					`${ info.name } ${ info.version } (${ info.license })`,
					file
						? fs
								.readFileSync( path.join( dir, file ), 'utf8' )
								.trim()
						: `See https://www.npmjs.com/package/${ info.name }`,
				].join( '\n\n' )
			);
		};
		[ ...modules ].forEach( visit );
		return packages.size
			? [ ...new Set( packages.values() ) ]
					.sort()
					.join( `\n\n${ '-'.repeat( 72 ) }\n\n` ) + '\n'
			: '';
	}
}

module.exports = [
	{
		...scriptConfig,
		plugins: [
			...scriptConfig.plugins,
			new LicensesPlugin( 'third-party-licenses.txt' ),
		],
		entry: () => ( {
			...( typeof scriptConfig.entry === 'function'
				? scriptConfig.entry()
				: scriptConfig.entry ),
			'editor/index': './src/editor/index.js',
			'editor/classic': './src/editor/classic.js',
			'editor/bindings': './src/editor/bindings.js',
			'admin/index': './src/admin/index.js',
			'admin/attendance': './src/admin/attendance.js',
		} ),
	},
	{
		...moduleConfig,
		plugins: [
			...moduleConfig.plugins,
			new LicensesPlugin( 'third-party-licenses-modules.txt' ),
		],
		entry: () => ( {
			...( typeof moduleConfig.entry === 'function'
				? moduleConfig.entry()
				: moduleConfig.entry ),
			'modules/rsvp/view': './src/modules/rsvp/view.js',
			'modules/tickets/view': './src/modules/tickets/view.js',
		} ),
	},
];
