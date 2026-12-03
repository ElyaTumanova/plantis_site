<?php
/**
 * Plugin Name: Misty Product SQL Trace
 * Description: Показывает источники повторяющихся запросов терминов в редакторе товара.
 */

defined( 'ABSPATH' ) || exit;

if (
	'1' !== ( $_GET['misty_timing'] ?? '' )
	|| '1' !== ( $_GET['misty_product_sql'] ?? '' )
) {
	return;
}

add_action( 'shutdown', static function (): void {
	if ( ! function_exists( 'get_current_screen' ) ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'post' !== $screen->base || 'product' !== $screen->post_type ) {
		return;
	}

	global $wpdb;

	$groups = [];

	foreach ( $wpdb->queries ?? [] as $query ) {
		[ $sql, $seconds, $caller ] = $query + [ '', 0, '' ];

		if (
			! preg_match( '/^\s*SELECT\s+DISTINCT\s+t\.term_id\b/i', $sql )
			|| ! preg_match( "/\\btt\\.taxonomy\\s+IN\\s*\\(\\s*'([^']+)'\\s*\\)/i", $sql, $taxonomy )
			|| ! preg_match( "/\\btr\\.object_id\\s+IN\\s*\\(\\s*'?([0-9]+)'?\\s*\\)/i", $sql, $object )
		) {
			continue;
		}

		$type = stripos( $sql, $wpdb->termmeta ) !== false
			? 'Terms with termmeta'
			: 'Terms without termmeta';

		$source = $caller ?: 'Caller unavailable';

		if ( ! isset( $groups[ $type ][ $source ] ) ) {
			$groups[ $type ][ $source ] = [
				'calls' => 0,
				'ms'    => 0.0,
				'pairs' => [],
			];
		}

		$pair = $taxonomy[1] . ':' . $object[1];
		$groups[ $type ][ $source ]['calls']++;
		$groups[ $type ][ $source ]['ms'] += (float) $seconds * 1000;
		$groups[ $type ][ $source ]['pairs'][ $pair ] = true;
	}

	$report = "\nMisty Product SQL Trace\n";

	if ( ! $groups ) {
		$report .= "No matching queries recorded.\n";
	}

	foreach ( $groups as $type => $sources ) {
		uasort( $sources, static function ( array $a, array $b ): int {
			return $b['ms'] <=> $a['ms'];
		} );

		$report .= "\n" . $type . "\n";

		foreach ( array_slice( $sources, 0, 10, true ) as $source => $data ) {
			$unique = count( $data['pairs'] );

			$report .= sprintf(
				"%.2fms | %d calls | %d unique pairs | %d repeats\n  %s\n",
				$data['ms'],
				$data['calls'],
				$unique,
				$data['calls'] - $unique,
				$source
			);
		}
	}

	// Не даём содержимому отчёта закрыть HTML-комментарий.
	echo '<!--' . str_replace( [ '--', '<', '>' ], [ '––', '‹', '›' ], $report ) . "-->\n";
}, 999998 );