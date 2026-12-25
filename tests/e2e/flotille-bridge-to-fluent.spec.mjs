/**
 * Flotille Bridge to Fluent on a WordPress multisite: Playwright's baseURL is its main site, logged in as a super
 * admin, and WP-CLI reaches it (WordPress in the folder E2E_WP_PATH names, or where WP-CLI finds it from the current
 * folder). The plugin must be active for the whole network.
 *
 * Settings: an event switched on with its points, a reward added, saved and kept after a reload; accessibility (axe,
 * WCAG 2.2 AA). Contacts: overview only, a consent slug and a list, kept after a reload (axe). Points: the screen lists the history, Adjust points gives a test member points with a reason, the
 * balance follows. The Points block: a login link for visitors, the balance for the member. A visitor gets nothing
 * from the REST routes. The settings are put back and everything made here is deleted at the end.
 */
import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { test, expect } from '@playwright/test';

const SLUG = 'flotille-bridge-to-fluent';
const OPTION = 'flotille_bridge_to_fluent_settings';
const SETTINGS = `/wp-admin/network/admin.php?page=${ SLUG }-settings`;
const POINTS = `/wp-admin/network/admin.php?page=${ SLUG }`;
const STAMP = Date.now();
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ];
const WP_PATH = process.env.E2E_WP_PATH
	? [ `--path=${ process.env.E2E_WP_PATH }` ]
	: [];

test.describe.configure( { mode: 'serial' } );

let root = '';
let saved = null;
let member = 0;
let page = 0;

const wp = ( ...args ) =>
	execFileSync( 'wp', [ ...args, ...WP_PATH, `--url=${ root }/` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
const tryWp = ( ...args ) => {
	try {
		return wp( ...args );
	} catch {
		return null;
	}
};

test.beforeAll( () => {
	root = test.info().project.use.baseURL;
	saved = tryWp( 'site', 'option', 'get', OPTION, '--format=json' );
	member = Number(
		wp(
			'user',
			'create',
			`btfmember${ STAMP }`,
			`btfmember${ STAMP }@example.com`,
			'--role=subscriber',
			`--user_pass=Pw-${ STAMP }`,
			'--porcelain'
		)
	);
	page = Number(
		wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			`--post_title=Points ${ STAMP }`,
			'--post_content=<!-- wp:flotille-bridge-to-fluent/points /-->',
			'--porcelain'
		)
	);
} );

test.afterAll( () => {
	if ( page ) {
		tryWp( 'post', 'delete', String( page ), '--force' );
	}
	if ( member ) {
		// Deleting the account deletes its points history too.
		tryWp( 'user', 'delete', String( member ), '--network', '--yes' );
	}
	if ( saved ) {
		tryWp( 'site', 'option', 'update', OPTION, saved, '--format=json' );
	} else {
		tryWp( 'site', 'option', 'delete', OPTION );
	}
} );

test( 'settings: an event and a reward are saved and kept', async ( {
	page: tab,
} ) => {
	await tab.goto( SETTINGS );
	await expect(
		tab.getByRole( 'heading', { name: 'Points for each event' } )
	).toBeVisible();
	const event = tab.getByRole( 'checkbox', { name: /Writes a post/ } );
	await event.check();
	await tab.getByRole( 'button', { name: 'Add a reward' } ).click();
	await tab.getByLabel( 'Name' ).last().fill( `Reward ${ STAMP }` );
	await tab.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( tab.locator( '.components-notice' ).getByText( 'Settings saved.' ) ).toBeVisible();

	await tab.reload();
	await expect(
		tab.getByRole( 'checkbox', { name: /Writes a post/ } )
	).toBeChecked();
	await expect( tab.getByLabel( 'Name' ).last() ).toHaveValue(
		`Reward ${ STAMP }`
	);

	const results = await new AxeBuilder( { page: tab } )
		.include( '#flotille-bridge-to-fluent-admin' )
		.withTags( WCAG )
		.analyze();
	expect( results.violations ).toEqual( [] );
} );

test( 'settings: contacts, overview only with consent and lists, kept', async ( {
	page: tab,
} ) => {
	await tab.goto( SETTINGS );
	await tab
		.getByRole( 'checkbox', { name: 'Subsite contacts to the main CRM' } )
		.check();
	await tab
		.getByRole( 'combobox', { name: 'Status on the CRM site' } )
		.selectOption( 'overview' );
	await tab
		.getByRole( 'textbox', { name: 'Consent tags or lists (slugs)' } )
		.fill( 'Global News, global-news' );
	await tab
		.getByRole( 'textbox', { name: 'Lists on the CRM site (slugs)' } )
		.fill( 'language' );
	const deletions = tab.getByRole( 'checkbox', {
		name: 'Deletions reach the other sites',
	} );
	await expect( deletions ).not.toBeChecked();
	await deletions.check();
	await tab.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( tab.locator( '.components-notice' ).getByText( 'Settings saved.' ) ).toBeVisible();

	await tab.reload();
	await expect(
		tab.getByRole( 'combobox', { name: 'Status on the CRM site' } )
	).toHaveValue( 'overview' );
	await expect(
		tab.getByRole( 'textbox', { name: 'Consent tags or lists (slugs)' } )
	).toHaveValue( 'global-news' );
	await expect(
		tab.getByRole( 'textbox', { name: 'Lists on the CRM site (slugs)' } )
	).toHaveValue( 'language' );
	await expect(
		tab.getByRole( 'checkbox', { name: 'Deletions reach the other sites' } )
	).toBeChecked();

	const results = await new AxeBuilder( { page: tab } )
		.include( '#flotille-bridge-to-fluent-admin' )
		.withTags( WCAG )
		.analyze();
	expect( results.violations ).toEqual( [] );
} );

test( 'points: adjust a member’s points with a reason', async ( {
	page: tab,
} ) => {
	await tab.goto( POINTS );
	await tab.getByRole( 'button', { name: 'Adjust points' } ).click();
	const dialog = tab.getByRole( 'dialog' );
	await dialog
		.getByRole( 'combobox', { name: 'Member' } )
		.fill( `btfmember${ STAMP }` );
	await dialog.getByRole( 'option' ).first().click();
	await dialog.getByLabel( /Points to add/ ).fill( '25' );
	await dialog.getByLabel( /Reason/ ).fill( `Test ${ STAMP }` );
	await dialog.getByRole( 'button', { name: 'Save' } ).click();
	await expect(
		tab.locator( '.components-notice' ).getByText( /Points saved\. New balance: 25\./ )
	).toBeVisible();
	await expect( tab.getByText( `Test ${ STAMP }` ) ).toBeVisible();

	const results = await new AxeBuilder( { page: tab } )
		.include( '#flotille-bridge-to-fluent-admin' )
		.withTags( WCAG )
		.analyze();
	expect( results.violations ).toEqual( [] );
} );

test( 'the Points block: a login link for visitors, the balance for the member', async ( {
	browser,
} ) => {
	const url = wp( 'post', 'url', String( page ) );
	const visitor = await browser.newContext( { storageState: undefined } );
	const tab = await visitor.newPage();
	await tab.goto( url );
	await expect(
		tab.getByRole( 'link', { name: 'Log in to see your points.' } )
	).toBeVisible();

	const response = await tab.request.post(
		`${ root }/wp-json/${ SLUG }/v1/points/redeem`,
		{ data: { reward: 'x' } }
	);
	expect( response.status() ).toBe( 401 );
	for ( const route of [
		'points/entries',
		'settings',
		'members?search=a',
	] ) {
		expect(
			(
				await tab.request.get(
					`${ root }/wp-json/${ SLUG }/v1/${ route }`
				)
			).status()
		).toBe( 401 );
	}

	await tab.goto( `${ root }/wp-login.php` );
	await tab
		.getByLabel( 'Username or Email Address' )
		.fill( `btfmember${ STAMP }` );
	await tab.getByLabel( 'Password', { exact: true } ).fill( `Pw-${ STAMP }` );
	await tab.getByRole( 'button', { name: 'Log In' } ).click();
	await tab.goto( url );
	await expect( tab.getByText( 'Your points: 25' ) ).toBeVisible();
	await visitor.close();
} );
