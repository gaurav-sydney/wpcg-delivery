<?php
/**
 * Premium listing page. Uses the theme's own header and footer so the site design stays as it is.
 * Every section reads from the listing; a section with nothing to show is left out, or shown as a labelled
 * sample when the listing is in demo mode.
 *
 * @package wpcg-premium-listing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$d        = wpcg_pl_current();
$sections = wpcg_pl_sections( $d );
$name     = $d['name'];

$tz   = wp_timezone();
$now  = new DateTimeImmutable( 'now', $tz );
$day  = strtolower( $now->format( 'l' ) );
$open = $d['hours'] ? wpcg_pl_open_now( $d['hours'], $day, $now->format( 'H:i' ) ) : null;

$nav = array(
	'about'   => 'About',
	'events'  => 'In the community',
	'gallery' => 'Photos',
	'hours'   => 'Hours',
	'reviews' => 'Reviews',
	'faqs'    => 'FAQs',
	'jobs'    => 'Jobs',
	'contact' => 'Contact',
	'related' => 'Nearby',
);

/**
 * Sample block for an empty section in demo mode.
 *
 * @param string $title Label after "Sample:".
 * @param string $text  What appears once the business supplies it.
 */
$sample = function ( $title, $text ) {
	echo '<div class="wpcg-pl-sample"><span class="wpcg-pl-sample__tag">Sample: ' . esc_html( $title ) . '</span><p>' . esc_html( $text ) . '</p></div>';
};

$icon = function ( $name ) {
	$paths = array(
		'phone' => 'M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z',
		'mail'  => 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm8 7.2L4.8 7v10h14.4V7z',
		'pin'   => 'M12 2a7 7 0 0 1 7 7c0 5.2-7 13-7 13S5 14.2 5 9a7 7 0 0 1 7-7zm0 4.5A2.5 2.5 0 1 0 12 11.5 2.5 2.5 0 0 0 12 6.5z',
		'insta' => 'M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2zm4.5 5a5 5 0 1 0 0 10 5 5 0 0 0 0-10zm0 2a3 3 0 1 1 0 6 3 3 0 0 1 0-6zm5.3-3.3a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4z',
		'web'   => 'M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm6.9 9a8 8 0 0 0-4-6.1 15 15 0 0 1 1.6 6.1zM12 4.1A13 13 0 0 0 10 11h4a13 13 0 0 0-2-6.9zM5.1 11h2.4a15 15 0 0 1 1.6-6.1 8 8 0 0 0-4 6.1zm0 2a8 8 0 0 0 4 6.1A15 15 0 0 1 7.5 13zm4.9 0a13 13 0 0 0 2 6.9 13 13 0 0 0 2-6.9zm6.5 0a15 15 0 0 1-1.6 6.1 8 8 0 0 0 4-6.1z',
		'cal'   => 'M7 2v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2zm-2 8h14v9H5z',
	);
	return '<svg class="wpcg-pl-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . esc_attr( $paths[ $name ] ) . '"/></svg>';
};

get_header();
?>
<main id="wpcg-premium" class="wpcg-pl" data-url="<?php echo esc_url( $d['url'] ); ?>">

	<header class="wpcg-pl-hero">
		<div class="wpcg-pl-wrap wpcg-pl-hero__inner">
			<nav class="wpcg-pl-crumbs" aria-label="Breadcrumb">
				<?php
				$crumbs = array_values( $d['breadcrumbs'] );
				foreach ( $crumbs as $i => $c ) {
					if ( $i === count( $crumbs ) - 1 ) {
						echo '<span aria-current="page">' . esc_html( $c[0] ) . '</span>';
					} else {
						echo '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a><span aria-hidden="true"> / </span>';
					}
				}
				?>
			</nav>
			<div class="wpcg-pl-hero__id">
				<?php if ( $d['logo'] ) : ?>
					<div class="wpcg-pl-logo">
						<?php echo wp_get_attachment_image( $d['logo'], 'medium', false, array( 'alt' => $name . ' logo', 'loading' => 'eager' ) ); ?>
					</div>
				<?php endif; ?>
				<div>
					<p class="wpcg-pl-chips">
						<?php if ( $d['category'] && ! is_wp_error( $d['category'][1] ) ) : ?>
							<a class="wpcg-pl-chip" href="<?php echo esc_url( $d['category'][1] ); ?>"><?php echo esc_html( $d['category'][0] ); ?></a>
						<?php endif; ?>
						<?php if ( $d['location'] && ! is_wp_error( $d['location'][1] ) ) : ?>
							<a class="wpcg-pl-chip" href="<?php echo esc_url( $d['location'][1] ); ?>"><?php echo esc_html( $d['location'][0] ); ?></a>
						<?php endif; ?>
						<?php if ( $open ) : ?>
							<span class="wpcg-pl-chip wpcg-pl-chip--<?php echo $open['open'] ? 'open' : 'closed'; ?>"><?php echo esc_html( $open['label'] ); ?></span>
						<?php endif; ?>
					</p>
					<h1 class="wpcg-pl-name"><?php echo esc_html( $name ); ?></h1>
					<?php if ( $d['tagline'] ) : ?>
						<p class="wpcg-pl-tagline"><?php echo esc_html( $d['tagline'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="wpcg-pl-actions">
				<?php if ( $d['book_url'] ) : ?>
					<a class="wpcg-pl-btn wpcg-pl-btn--primary" href="<?php echo esc_url( $d['book_url'] ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'cal' ); // phpcs:ignore ?><span><?php echo esc_html( $d['book_label'] ?: 'Book now' ); ?></span></a>
				<?php endif; ?>
				<?php if ( $d['phone'] ) : ?>
					<a class="wpcg-pl-btn<?php echo $d['book_url'] ? '' : ' wpcg-pl-btn--primary'; ?>" href="tel:<?php echo esc_attr( $d['phone']['e164'] ); ?>"><?php echo $icon( 'phone' ); // phpcs:ignore ?><span>Call</span></a>
				<?php endif; ?>
				<?php if ( $d['email'] ) : ?>
					<a class="wpcg-pl-btn" href="mailto:<?php echo esc_attr( $d['email'] ); ?>"><?php echo $icon( 'mail' ); // phpcs:ignore ?><span>Email</span></a>
				<?php endif; ?>
				<a class="wpcg-pl-btn" href="<?php echo esc_url( $d['directions_url'] ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'pin' ); // phpcs:ignore ?><span>Directions</span></a>
				<?php if ( $d['instagram'] ) : ?>
					<a class="wpcg-pl-btn" href="<?php echo esc_url( $d['instagram'] ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'insta' ); // phpcs:ignore ?><span>Instagram</span></a>
				<?php endif; ?>
				<?php if ( $d['website'] ) : ?>
					<a class="wpcg-pl-btn" href="<?php echo esc_url( $d['website'] ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'web' ); // phpcs:ignore ?><span>Website</span></a>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<nav class="wpcg-pl-toc" aria-label="On this page">
		<div class="wpcg-pl-wrap wpcg-pl-toc__inner">
			<?php
			foreach ( $nav as $id => $label ) {
				if ( 'hide' !== $sections[ $id ] ) {
					echo '<a href="#' . esc_attr( $id ) . '">' . esc_html( $label ) . '</a>';
				}
			}
			?>
		</div>
	</nav>

	<div class="wpcg-pl-wrap wpcg-pl-grid">
		<div class="wpcg-pl-main">

			<section id="about" class="wpcg-pl-card">
				<h2>About <?php echo esc_html( $name ); ?></h2>
				<?php if ( $d['show_copy'] ) : ?>
					<?php if ( 'approved' !== $d['copy_status'] ) : ?>
						<p class="wpcg-pl-draft">Draft description, waiting for <?php echo esc_html( $name ); ?> to approve it</p>
					<?php endif; ?>
					<div class="wpcg-pl-prose"><?php echo wp_kses_post( wpautop( $d['copy'] ) ); ?></div>
				<?php else : ?>
					<div class="wpcg-pl-prose"><?php echo $d['description_html']; // phpcs:ignore -- kses'd in wpcg_pl_listing_html(). ?></div>
				<?php endif; ?>
			</section>

			<?php if ( 'show' === $sections['events'] ) : ?>
				<section id="events" class="wpcg-pl-card">
					<h2><?php echo $d['events_upcoming'] ? 'Coming up' : 'In the community'; ?></h2>
					<?php if ( ! $d['events_upcoming'] ) : ?>
						<p class="wpcg-pl-muted">Recent events <?php echo esc_html( $name ); ?> ran with the Wentworth Point community.</p>
					<?php endif; ?>
					<ul class="wpcg-pl-events">
						<?php
						foreach ( $d['events_upcoming'] ?: $d['events_past'] as $e ) {
							// The Events Calendar stores _EventStartDate in the site's local time already.
							$dt = new DateTimeImmutable( $e[2], wp_timezone() );
							echo '<li><a href="' . esc_url( $e[1] ) . '"><span class="wpcg-pl-date"><b>' . esc_html( $dt->format( 'j' ) ) . '</b>' . esc_html( $dt->format( 'M Y' ) ) . '</span><span>' . esc_html( $e[0] ) . '<small>' . esc_html( $dt->format( 'l, g:ia' ) ) . '</small></span></a></li>';
						}
						?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( 'hide' !== $sections['gallery'] ) : ?>
				<section id="gallery" class="wpcg-pl-card">
					<h2>Photos</h2>
					<?php if ( 'show' === $sections['gallery'] ) : ?>
						<div class="wpcg-pl-gallery">
							<?php
							foreach ( $d['gallery'] as $img ) {
								$full = wp_get_attachment_image_url( $img, 'large' );
								echo '<a href="' . esc_url( $full ) . '">' . wp_get_attachment_image( $img, 'medium_large', false, array( 'loading' => 'lazy' ) ) . '</a>';
							}
							?>
						</div>
					<?php else : ?>
						<?php $sample( 'photo gallery', 'Photos the business supplies once: shopfront, classes in action, finished work. WPCG adds alt text and publishes them here and on Google.' ); ?>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( 'hide' !== $sections['reviews'] ) : ?>
				<section id="reviews" class="wpcg-pl-card">
					<h2>Reviews</h2>
					<?php if ( 'show' === $sections['reviews'] ) : ?>
						<p>Reviews for <?php echo esc_html( $name ); ?> live on Google.</p>
						<p class="wpcg-pl-actions wpcg-pl-actions--plain">
							<?php if ( $d['gbp_maps_url'] ) : ?>
								<a class="wpcg-pl-btn" href="<?php echo esc_url( $d['gbp_maps_url'] ); ?>" target="_blank" rel="noopener"><span>Read reviews on Google</span></a>
							<?php endif; ?>
							<?php if ( $d['gbp_review_url'] ) : ?>
								<a class="wpcg-pl-btn" href="<?php echo esc_url( $d['gbp_review_url'] ); ?>" target="_blank" rel="noopener"><span>Write a review</span></a>
							<?php endif; ?>
						</p>
					<?php else : ?>
						<?php $sample( 'Google reviews', 'Optional. If the business has a Google Business Profile, its review and map links appear here so residents can read and leave reviews. If it has none, this section stays hidden.' ); ?>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( 'show' === $sections['faqs'] ) : ?>
				<section id="faqs" class="wpcg-pl-card">
					<h2>Questions</h2>
					<?php foreach ( $d['faqs'] as $i => $f ) : ?>
						<details class="wpcg-pl-faq"<?php echo 0 === $i ? ' open' : ''; ?>>
							<summary><?php echo esc_html( $f[0] ); ?></summary>
							<p><?php echo esc_html( $f[1] ); ?></p>
						</details>
					<?php endforeach; ?>
				</section>
			<?php endif; ?>

			<?php if ( 'hide' !== $sections['jobs'] ) : ?>
				<section id="jobs" class="wpcg-pl-card">
					<h2>Jobs at <?php echo esc_html( $name ); ?></h2>
					<?php if ( 'show' === $sections['jobs'] ) : ?>
						<ul class="wpcg-pl-links">
							<?php
							foreach ( $d['jobs'] as $j ) {
								echo '<li><a href="' . esc_url( $j[1] ) . '">' . esc_html( $j[0] ) . '</a></li>';
							}
							?>
						</ul>
					<?php else : ?>
						<?php $sample( 'jobs', 'Jobs the business posts on the WPCG Local Jobs board show here too. With no open jobs, this section stays hidden.' ); ?>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</div>

		<aside class="wpcg-pl-side">
			<section id="contact" class="wpcg-pl-card">
				<h2>Contact</h2>
				<ul class="wpcg-pl-contact">
					<li><?php echo $icon( 'pin' ); // phpcs:ignore ?><span><?php echo esc_html( $d['hide_street'] || ! $d['street'] ? $d['locality'] : $d['street'] . ', ' . $d['locality'] ); ?></span></li>
					<?php if ( $d['phone'] ) : ?>
						<li><?php echo $icon( 'phone' ); // phpcs:ignore ?><a href="tel:<?php echo esc_attr( $d['phone']['e164'] ); ?>"><?php echo esc_html( $d['phone']['display'] ); ?></a></li>
					<?php endif; ?>
					<?php if ( $d['email'] ) : ?>
						<li><?php echo $icon( 'mail' ); // phpcs:ignore ?><a href="mailto:<?php echo esc_attr( $d['email'] ); ?>"><?php echo esc_html( $d['email'] ); ?></a></li>
					<?php endif; ?>
					<?php if ( $d['instagram'] ) : ?>
						<li><?php echo $icon( 'insta' ); // phpcs:ignore ?><a href="<?php echo esc_url( $d['instagram'] ); ?>" target="_blank" rel="noopener">@<?php echo esc_html( $d['instagram_handle'] ); ?></a></li>
					<?php endif; ?>
					<?php if ( $d['website'] ) : ?>
						<li><?php echo $icon( 'web' ); // phpcs:ignore ?><a href="<?php echo esc_url( $d['website'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $d['website'] ) ) ); ?></a></li>
					<?php endif; ?>
				</ul>
				<div class="wpcg-pl-map" data-map-query="<?php echo esc_attr( $d['map_query'] ); ?>">
					<a class="wpcg-pl-btn wpcg-pl-btn--wide" href="<?php echo esc_url( $d['directions_url'] ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'pin' ); // phpcs:ignore ?><span>Get directions</span></a>
				</div>
			</section>

			<?php if ( 'hide' !== $sections['hours'] ) : ?>
				<section id="hours" class="wpcg-pl-card">
					<h2>Opening hours</h2>
					<?php if ( 'show' === $sections['hours'] ) : ?>
						<table class="wpcg-pl-hours">
							<?php
							foreach ( WPCG_PL_DAYS as $dd ) {
								if ( ! array_key_exists( $dd, $d['hours'] ) ) {
									continue;
								}
								$txt = $d['hours'][ $dd ] ? implode(
									', ',
									array_map(
										function ( $r ) {
											return wpcg_pl_time12( $r[0] ) . ' to ' . wpcg_pl_time12( $r[1] );
										},
										$d['hours'][ $dd ]
									)
								) : 'Closed';
								echo '<tr' . ( $dd === $day ? ' class="is-today"' : '' ) . '><th>' . esc_html( ucfirst( $dd ) ) . '</th><td>' . esc_html( $txt ) . '</td></tr>';
							}
							?>
						</table>
					<?php else : ?>
						<?php $sample( 'opening hours', 'Hours the business confirms, Monday to Sunday, with today highlighted and an open or closed sign that updates by itself.' ); ?>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<section class="wpcg-pl-card wpcg-pl-qr">
				<h2>Scan to open this page</h2>
				<div class="wpcg-pl-qr__code" data-qr="<?php echo esc_url( $d['url'] ); ?>" role="img" aria-label="QR code for this page"></div>
				<p class="wpcg-pl-muted">Print it for flyers, counters and menus.</p>
				<a class="wpcg-pl-btn wpcg-pl-btn--wide wpcg-pl-qr__dl" href="#" download="<?php echo esc_attr( sanitize_title( $name ) ); ?>-qr.png"><span>Download QR code</span></a>
			</section>
		</aside>
	</div>

	<?php if ( 'show' === $sections['related'] ) : ?>
		<section id="related" class="wpcg-pl-wrap wpcg-pl-related">
			<?php if ( $d['related'] ) : ?>
				<h2>Read more</h2>
				<div class="wpcg-pl-tiles">
					<?php
					foreach ( $d['related'] as $r ) {
						echo '<a class="wpcg-pl-tile" href="' . esc_url( $r[1] ) . '"><small>' . esc_html( $r[2] ) . '</small><span>' . esc_html( $r[0] ) . '</span></a>';
					}
					?>
				</div>
			<?php endif; ?>
			<?php if ( $d['nearby'] ) : ?>
				<h2>More local businesses</h2>
				<div class="wpcg-pl-tiles">
					<?php
					foreach ( $d['nearby'] as $r ) {
						echo '<a class="wpcg-pl-tile" href="' . esc_url( $r[1] ) . '"><small>' . esc_html( $r[2] ) . '</small><span>' . esc_html( $r[0] ) . '</span></a>';
					}
					?>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( $d['demo'] ) : ?>
		<p class="wpcg-pl-wrap wpcg-pl-legend">Blocks marked Sample show what appears once the business supplies those details. Everything else on this page is from the business's own listing and WPCG's records.</p>
	<?php endif; ?>
</main>
<?php
get_footer();
