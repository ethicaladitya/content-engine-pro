<?php
/**
 * Job import helpers. Read-only; run on any install with the plugin active:
 *   wp eval-file tests/test-job-helpers.php
 */
use ContentEnginePro\Jobs\JobAggregator;
use ContentEnginePro\Jobs\CareerScraper;

// Production PHP compiles assert() out, so check explicitly.
function cep_t( bool $ok ): void {
	static $n = 0;
	$n++;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL check #$n\n" );
		exit( 1 );
	}
}

cep_t( JobAggregator::strip_company_prefix( 'Salesloft: HR Enablement Lead', 'Salesloft' ) === 'HR Enablement Lead' );
cep_t( JobAggregator::strip_company_prefix( 'Vested, Inc.: Senior Software Engineer', 'Vested, Inc.' ) === 'Senior Software Engineer' );
cep_t( JobAggregator::strip_company_prefix( 'Senior Systems Engineer', 'Servebolt' ) === 'Senior Systems Engineer' );
cep_t( JobAggregator::strip_company_prefix( 'Acme:', 'Acme' ) === 'Acme:' );
cep_t( JobAggregator::strip_company_prefix( 'Fivetran : Resident Solution Architect', 'Fivetran' ) === 'Resident Solution Architect' );
cep_t( JobAggregator::strip_company_prefix( '6sense: Staff Security Engineer', '6sense' ) === 'Staff Security Engineer' );
cep_t( JobAggregator::strip_company_prefix( 'A.B (C): Role', 'A.B (C)' ) === 'Role' );

// Company from a "Company: Title" feed title.
$company = static function ( string $title ): string {
	$m = new ReflectionMethod( JobAggregator::class, 'extract_company' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	return $m->invoke( null, $title, '', new SimpleXMLElement( '<item/>' ) );
};
cep_t( 'Fivetran' === $company( 'Fivetran : Principal Software Engineer, Data Lakes' ) );
cep_t( '6sense' === $company( '6sense: Staff Security Engineer – AppSec' ) );
cep_t( 'Salesloft' === $company( 'Salesloft: HR Enablement Lead' ) );
cep_t( '' === $company( 'Senior Systems Engineer' ) );
cep_t( '' === $company( 'remote work: senior engineer' ) );
// jobs.wordpress.net's posting account is not the employer.
$wporg_item = new SimpleXMLElement( '<item xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:creator>jobposter</dc:creator></item>' );
$m = new ReflectionMethod( JobAggregator::class, 'extract_company' );
if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
cep_t( '' === $m->invoke( null, 'WordPress Theme & Plugin Developer', '', $wporg_item ) );

// jobs.wordpress.net job page sidebar.
$side = '<h3>Job Details</h3><div class="job-sidebar__detail"><span class="job-sidebar__detail-label">Company</span>
	<span class="job-sidebar__detail-value">
	Steward Web Development					</span></div><div class="job-sidebar__detail">
	<span class="job-sidebar__detail-label">Job Type</span><span class="job-sidebar__detail-value">Full Time</span></div>
	<div class="job-sidebar__detail"><span class="job-sidebar__detail-label">Location</span><span class="job-sidebar__detail-value">N/A</span></div>
	<div class="job-sidebar__detail"><span class="job-sidebar__detail-label">Budget</span><span class="job-sidebar__detail-value">4,800-5,600 USD / Month</span></div>';
$d = JobAggregator::parse_wporg_job_details( $side );
cep_t( 'Steward Web Development' === $d['company'] && 'Full Time' === $d['job_type'] && '4,800-5,600 USD / Month' === $d['salary'] );
$d = JobAggregator::parse_wporg_job_details( '<span class="job-sidebar__detail-label">Budget</span><span class="job-sidebar__detail-value">N/A</span>' );
cep_t( '' === $d['salary'] && '' === $d['company'] );
$d = JobAggregator::parse_wporg_job_details( '<span class="job-sidebar__detail-label">Company</span><span class="job-sidebar__detail-value">A &amp; B Ltd</span>' );
cep_t( 'A & B Ltd' === $d['company'] );

cep_t( JobAggregator::build_job_slug( 'Salesloft', 'Salesloft: HR Enablement Lead' ) === 'salesloft-hr-enablement-lead' );
cep_t( JobAggregator::build_job_slug( 'Salesloft', 'HR Enablement Lead' ) === 'salesloft-hr-enablement-lead' );
cep_t( JobAggregator::build_job_slug( 'Fueled', 'Fueled Design Lead' ) === 'fueled-design-lead' );
cep_t( JobAggregator::build_job_slug( 'Kinsta', 'Kinstant Search Engineer' ) === 'kinsta-kinstant-search-engineer' );

$call = static function ( string $method, ...$args ) {
	$m = new ReflectionMethod( CareerScraper::class, $method );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	return $m->invoke( null, ...$args );
};

// rtCamp card: title, location and team in separate elements.
$card  = '<a href="/job/seo-executive/"><div><p>SEO Executive</p></div><div><span>Remote</span><span>Marketing</span></div></a>';
$links = $call( 'extract_job_links', "<html><body>$card</body></html>", 'https://careers.rtcamp.com/' );
cep_t( 'SEO Executive' === $links[0]['title'] && 'https://careers.rtcamp.com/job/seo-executive/' === $links[0]['url'] );
// Plain link text is unchanged.
$links = $call( 'extract_job_links', '<a href="/jobs/wordpress-developer/">WordPress Developer</a>', 'https://example.com/careers/' );
cep_t( 'WordPress Developer' === $links[0]['title'] );

// wpremotework (Breakdance): the job body, not the related-jobs sidebar.
$body = str_repeat( 'Servebolt is a managed hosting company. ', 5 );
$page = '<div class="entry-content">' . str_repeat( 'Fueled Senior Systems Engineer DevOps Remote. ', 5 ) . '</div>'
	. '<div class="bde-rich-text breakdance-rich-text-styles"><h2>About</h2><p>' . $body . '</p></div>';
cep_t( false !== strpos( $call( 'extract_body_html', "<html><body>$page</body></html>" ), 'managed hosting' ) );

// Budget must contain a number.
$d = JobAggregator::parse_wporg_job_details( '<span class="job-sidebar__detail-label">Budget</span><span class="job-sidebar__detail-value">Not sure we have to explain before confirming</span>' );
cep_t( '' === $d['salary'] );

// Feed HTML keeps its structure, loses layout wrappers and anything unsafe.
$wwr = '<p><strong>Headquarters:</strong> Remote - United States</p><div class="content-intro"><div class="x"><div>Reddit is a community.</div></div></div>'
	. '<p><strong>About the Role</strong></p><p>Build things.&nbsp;</p><ul><li>One</li><li onclick="x()">Two</li></ul>'
	. '<p></p><script>alert(1)</script><h1>Big</h1><span style="color:red">inline</span> <a href="https://example.com/apply" style="x">apply</a>';
$h = JobAggregator::description_html( $wwr );
cep_t( false !== strpos( $h, '<p>Reddit is a community.</p>' ) );
cep_t( false !== strpos( $h, '<h3>About the Role</h3>' ) );
cep_t( false !== strpos( $h, '<li>Two</li>' ) && false === strpos( $h, 'onclick' ) );
cep_t( false === strpos( $h, '<script' ) && false === strpos( $h, 'alert' ) && false === strpos( $h, '<div' ) && false === strpos( $h, '<span' ) );
cep_t( false !== strpos( $h, '<h2>Big</h2>' ) && false === strpos( $h, '<p></p>' ) && false === strpos( $h, '&nbsp;' ) );
cep_t( false !== strpos( $h, '<a rel="nofollow noopener" target="_blank" href="https://example.com/apply">apply</a>' ) );
cep_t( false !== strpos( $h, '<p><strong>Headquarters:</strong> Remote - United States</p>' ) );

// Old run-on descriptions read as paragraphs; the in-text apply line goes.
$old = '<p>Headquarters: New York' . "\n" . ' ' . str_repeat( 'Maven is a clinic. ', 30 ) . "\n" . 'About the role ' . str_repeat( 'x ', 20 ) . '</p>'
	. "\n" . '<p><a href="https://weworkremotely.com/x" target="_blank" rel="noopener noreferrer">Apply for this position →</a></p>';
$t = \ContentEnginePro\Frontend\Frontend::tidy_job_html( $old );
cep_t( 3 === substr_count( $t, '<p>' ) && false === strpos( $t, 'Apply for this position' ) );
cep_t( '<p>Short' . "\n" . 'line</p>' === \ContentEnginePro\Frontend\Frontend::tidy_job_html( '<p>Short' . "\n" . 'line</p>' ) );

echo "ok\n";

// applicantLocationRequirements: only a real Country, never "Remote" or a region
// (Google: "Invalid object type for field 'applicantLocationRequirements'").
$applicant = static function ( string $loc, string $country ): array {
	$m = new ReflectionMethod( \ContentEnginePro\Publisher\SchemaInjector::class, 'build_applicant_location' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	$o = ( new ReflectionClass( \ContentEnginePro\Publisher\SchemaInjector::class ) )->newInstanceWithoutConstructor();
	return $m->invoke( $o, $loc, $country );
};
cep_t( [ '@type' => 'Country', 'name' => 'US' ] === $applicant( 'Remote, USA', 'US' ) );
cep_t( [] === $applicant( 'Remote', '' ) );
cep_t( [] === $applicant( 'Remote - EMEA', '' ) );
cep_t( [] === $applicant( '', '' ) );
cep_t( [ [ '@type' => 'Country', 'name' => 'BR' ], [ '@type' => 'Country', 'name' => 'AR' ] ] === ( static function () {
	$m = new ReflectionMethod( \ContentEnginePro\Publisher\SchemaInjector::class, 'build_applicant_location' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	return $m->invoke( ( new ReflectionClass( \ContentEnginePro\Publisher\SchemaInjector::class ) )->newInstanceWithoutConstructor(), 'Remote', '', [ 'BR', 'AR' ] );
} )() );

// Countries from We Work Remotely's <country>/<region> and jobs.wordpress.net's Location.
cep_t( [ 'US' ] === JobAggregator::feed_countries( '🇺🇸 United States of America', 'Anywhere in the World' ) );
cep_t( [ 'PL', 'GB' ] === JobAggregator::feed_countries( '🇵🇱 Poland and 🇬🇧 United Kingdom of Great Britain and Northern Ireland', 'Anywhere in the World' ) );
cep_t( [ 'TR' ] === JobAggregator::feed_countries( '🇹🇷 Türkiye', '' ) );
cep_t( [ 'BA' ] !== JobAggregator::feed_countries( '🇧🇦 Bosnia and Herzegovina', '' ) && [ 'Bosnia and Herzegovina' ] === JobAggregator::feed_countries( '🇧🇦 Bosnia and Herzegovina', '' ) );
cep_t( [ 'US' ] === JobAggregator::feed_countries( '', 'USA Only' ) );
cep_t( [ 'GB' ] === JobAggregator::feed_countries( '', 'UK Only' ) );
cep_t( [] === JobAggregator::feed_countries( '', 'Europe Only' ) );
cep_t( [] === JobAggregator::feed_countries( '', 'Anywhere in the World' ) );
cep_t( 'AU' === JobAggregator::country_code( 'Australia' ) && '' === JobAggregator::country_code( 'N/A' ) && '' === JobAggregator::country_code( 'Remote - South Asia' ) );
$d = JobAggregator::parse_wporg_job_details( '<span class="job-sidebar__detail-label">Location</span><span class="job-sidebar__detail-value">Australia</span>' );
cep_t( 'Australia' === $d['location'] );
