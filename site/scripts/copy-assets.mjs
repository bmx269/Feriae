/**
 * Copies images the site shares with the plugin repo into the site, so there
 * is one source of truth: the WordPress.org screenshots and icon, and the
 * README's performance charts. The copies are git-ignored.
 */
import { cpSync, mkdirSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const site = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const repo = join( site, '..' );

const copy = ( from, to ) => {
	mkdirSync( dirname( to ), { recursive: true } );
	cpSync( from, to );
};

const shots = join( repo, '.wordpress-org' );
for ( const file of readdirSync( shots ) ) {
	if ( /^screenshot-\d+\.png$/.test( file ) ) {
		copy( join( shots, file ), join( site, 'src/assets/screenshots', file ) );
	}
}
for ( const file of readdirSync( join( repo, 'docs/performance' ) ) ) {
	copy(
		join( repo, 'docs/performance', file ),
		join( site, 'src/assets/performance', file )
	);
}
copy( join( repo, '.wordpress-org-src/mark.svg' ), join( site, 'src/assets/mark.svg' ) );
copy( join( repo, '.wordpress-org-src/mark.svg' ), join( site, 'public/favicon.svg' ) );
copy(
	join( repo, '.wordpress-org/banner-1544x500.png' ),
	join( site, 'public/social.png' )
);
