<?php
/**
 * Populated 16.2.13 stock-balance preservation fixture for the disposable
 * in-place upgrade E2E. Captures rows before the 16.2.18 package replacement
 * and verifies their immutable identity and quantities after the upgrade.
 *
 * This is deliberately synthetic and may run only inside the disposable CI site.
 */
if ( 'yes' !== getenv( 'STOCKLAND_DISPOSABLE_SITE' ) ) {
	fwrite( STDERR, "Refusing stock-balance upgrade fixture outside a disposable site.\n" );
	exit( 2 );
}

global $wpdb;
$mode = (string) getenv( 'STOCKLAND_UPGRADE_FIXTURE_MODE' );
$file = (string) getenv( 'STOCKLAND_UPGRADE_FIXTURE_FILE' );
if ( ! in_array( $mode, array( 'capture', 'verify' ), true ) || '' === $file ) {
	fwrite( STDERR, "Set STOCKLAND_UPGRADE_FIXTURE_MODE=capture|verify and STOCKLAND_UPGRADE_FIXTURE_FILE.\n" );
	exit( 2 );
}

$prefix = $wpdb->prefix;
$tables = array(
	'locations'     => $prefix . 'stock_locations',
	'products'      => $prefix . 'stock_products',
	'balances'      => $prefix . 'stock_balances',
	'transactions'  => $prefix . 'stock_transactions',
	'reservations'  => $prefix . 'stock_reservations',
);
$check = static function ( $label, $condition, $detail = '' ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL ' . $label . ( '' !== $detail ? ' :: ' . $detail : '' ) );
	}
	echo 'PASS ' . $label . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
};
$must_query = static function ( $result, $label ) use ( $wpdb ) {
	if ( false === $result || '' !== (string) $wpdb->last_error ) {
		throw new RuntimeException( $label . ': ' . $wpdb->last_error );
	}
	return $result;
};
$money_minor = static function ( $value ) {
	return (int) round( (float) $value * 100 );
};

try {
	foreach ( $tables as $key => $table ) {
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$check( 'required 16.2.13 table exists: ' . $key, $table === (string) $exists, (string) $exists );
	}

	if ( 'capture' === $mode ) {
		$location_rows = $wpdb->get_results(
			"SELECT id,location_name FROM {$tables['locations']} WHERE location_name IN ('Central Warehouse','Gerji') ORDER BY location_name",
			ARRAY_A
		);
		$locations = array();
		foreach ( (array) $location_rows as $row ) {
			$locations[ (string) $row['location_name'] ] = (int) $row['id'];
		}
		$check( 'baseline Central Warehouse location exists', isset( $locations['Central Warehouse'] ) );
		$check( 'baseline Gerji branch location exists', isset( $locations['Gerji'] ) );
		if ( ! isset( $locations['Central Warehouse'], $locations['Gerji'] ) ) {
			throw new RuntimeException( 'The baseline does not contain both required Stockland test locations.' );
		}

		$suffix = strtoupper( substr( hash( 'sha256', wp_generate_uuid4() ), 0, 8 ) );
		$sku_a  = 'STK-UPG-A-' . $suffix;
		$sku_b  = 'STK-UPG-B-' . $suffix;
		$products = array(
			array( 'sku' => $sku_a, 'product_name' => 'Upgrade preservation fixture A' ),
			array( 'sku' => $sku_b, 'product_name' => 'Upgrade preservation fixture B' ),
		);
		$variants = array();
		foreach ( $products as $product ) {
			$wpdb->last_error = '';
			$inserted = $wpdb->insert(
				$tables['products'],
				array(
					'sku'          => $product['sku'],
					'product_name' => $product['product_name'],
					'product_type' => 'SIMPLE',
				),
				array( '%s', '%s', '%s' )
			);
			$must_query( $inserted, 'Could not insert baseline Product Master fixture' );
			$variants[ $product['sku'] ] = (int) $wpdb->insert_id;
			$check( 'baseline Product Master variant created: ' . $product['sku'], $variants[ $product['sku'] ] > 0 );
		}

		$balance_specs = array(
			array( 'location_name' => 'Central Warehouse', 'sku' => $sku_a, 'variant_id' => $variants[ $sku_a ], 'physical_qty' => '13.25' ),
			array( 'location_name' => 'Central Warehouse', 'sku' => $sku_b, 'variant_id' => $variants[ $sku_b ], 'physical_qty' => '7.50' ),
			array( 'location_name' => 'Gerji', 'sku' => $sku_a, 'variant_id' => $variants[ $sku_a ], 'physical_qty' => '5.00' ),
			array( 'location_name' => 'Gerji', 'sku' => $sku_b, 'variant_id' => $variants[ $sku_b ], 'physical_qty' => '2.75' ),
		);
		$balances = array();
		foreach ( $balance_specs as $index => $spec ) {
			$location_id = $locations[ $spec['location_name'] ];
			$wpdb->last_error = '';
			$inserted = $wpdb->insert(
				$tables['balances'],
				array(
					'location_id' => $location_id,
					'sku'         => $spec['sku'],
					'variant_id'  => $spec['variant_id'],
					'physical_qty'=> $spec['physical_qty'],
				),
				array( '%d', '%s', '%d', '%f' )
			);
			$must_query( $inserted, 'Could not seed baseline stock_balances row ' . $index );
			$balances[] = array(
				'location_id'  => $location_id,
				'location_name'=> $spec['location_name'],
				'sku'          => $spec['sku'],
				'variant_id'   => $spec['variant_id'],
				'physical_qty' => $spec['physical_qty'],
			);
		}
		$check( 'four populated legacy stock_balances rows seeded', 4 === count( $balances ), 'total physical quantity=28.50' );

		$transaction_rows = array();
		foreach ( $balances as $index => $balance ) {
			$reference_id = 'UPG-' . $suffix . '-' . ( $index + 1 );
			$data = array(
				'location_id'    => $balance['location_id'],
				'sku'            => $balance['sku'],
				'variant_id'     => $balance['variant_id'],
				'movement_type'  => 'OPENING_BALANCE',
				'quantity_signed'=> $balance['physical_qty'],
				'reference_type' => 'UPGRADE_FIXTURE',
				'reference_id'   => $reference_id,
				'source_line_id' => '1',
				'transaction_date'=> '2026-11-30',
				'created_by'     => 1,
			);
			$wpdb->last_error = '';
			$inserted = $wpdb->insert( $tables['transactions'], $data );
			$must_query( $inserted, 'Could not seed baseline stock ledger transaction ' . $index );
			$transaction_rows[] = array(
				'id'              => (int) $wpdb->insert_id,
				'location_id'     => $balance['location_id'],
				'sku'             => $balance['sku'],
				'variant_id'      => $balance['variant_id'],
				'movement_type'   => 'OPENING_BALANCE',
				'quantity_signed' => $balance['physical_qty'],
				'reference_type'  => 'UPGRADE_FIXTURE',
				'reference_id'    => $reference_id,
				'source_line_id'  => '1',
				'transaction_date'=> '2026-11-30',
				'created_by'      => 1,
			);
		}
		$check( 'four matching immutable stock-ledger movements seeded', 4 === count( $transaction_rows ) );

		$requisition_id = 'UPG' . $suffix;
		$reservation_specs = array(
			array( 'location_name' => 'Central Warehouse', 'sku' => $sku_a, 'variant_id' => $variants[ $sku_a ], 'quantity_reserved' => '1.25' ),
			array( 'location_name' => 'Gerji', 'sku' => $sku_b, 'variant_id' => $variants[ $sku_b ], 'quantity_reserved' => '0.75' ),
		);
		$reservations = array();
		foreach ( $reservation_specs as $index => $spec ) {
			$data = array(
				'location_id'       => $locations[ $spec['location_name'] ],
				'sku'               => $spec['sku'],
				'variant_id'        => $spec['variant_id'],
				'requisition_id'    => $requisition_id,
				'quantity_reserved' => $spec['quantity_reserved'],
				'status'            => 'Active',
			);
			$wpdb->last_error = '';
			$inserted = $wpdb->insert( $tables['reservations'], $data );
			$must_query( $inserted, 'Could not seed baseline reservation ' . $index );
			$reservations[] = array_merge( $data, array( 'id' => (int) $wpdb->insert_id ) );
		}
		$check( 'two active legacy reservations seeded', 2 === count( $reservations ), 'reserved quantity=2.00' );

		$snapshot = array(
			'format'          => 1,
			'baseline'        => '16.2.13',
			'suffix'          => $suffix,
			'variants'        => $variants,
			'balances'        => $balances,
			'transactions'    => $transaction_rows,
			'reservations'    => $reservations,
			'physical_total'  => '28.50',
			'reserved_total'  => '2.00',
		);
		$encoded = wp_json_encode( $snapshot, JSON_PRETTY_PRINT );
		$written = file_put_contents( $file, $encoded );
		$check( 'baseline stock snapshot written', false !== $written, $file );
		echo "RESULT PASS: populated 16.2.13 stock fixture captured\n";
		exit( 0 );
	}

	if ( ! is_file( $file ) || ! is_readable( $file ) ) {
		throw new RuntimeException( 'Baseline stock snapshot is unavailable: ' . $file );
	}
	$snapshot = json_decode( file_get_contents( $file ), true );
	$check( 'captured snapshot is valid JSON and pinned to 16.2.13', is_array( $snapshot ) && 1 === (int) ( $snapshot['format'] ?? 0 ) && '16.2.13' === (string) ( $snapshot['baseline'] ?? '' ) );
	$suffix = (string) ( $snapshot['suffix'] ?? '' );
	$check( 'fixture marker is valid', 8 === strlen( $suffix ) && ctype_alnum( $suffix ), $suffix );

	$balance_skus = array_column( (array) ( $snapshot['balances'] ?? array() ), 'sku' );
	$balance_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT location_id,sku,variant_id,physical_qty FROM {$tables['balances']} WHERE sku IN (%s,%s) ORDER BY location_id,variant_id",
			(string) ( $balance_skus[0] ?? '' ),
			(string) ( $balance_skus[1] ?? '' )
		),
		ARRAY_A
	);
	$check( 'all four populated stock balances survived the in-place upgrade', is_array( $balance_rows ) && 4 === count( $balance_rows ), 'rows=' . count( (array) $balance_rows ) );
	$expected_balance_map = array();
	foreach ( (array) ( $snapshot['balances'] ?? array() ) as $row ) {
		$key = (int) $row['location_id'] . ':' . (int) $row['variant_id'];
		$expected_balance_map[ $key ] = $row;
	}
	$actual_balance_map = array();
	foreach ( (array) $balance_rows as $row ) {
		$key = (int) $row['location_id'] . ':' . (int) $row['variant_id'];
		$actual_balance_map[ $key ] = $row;
	}
	ksort( $expected_balance_map );
	ksort( $actual_balance_map );
	$balance_match = array_keys( $expected_balance_map ) === array_keys( $actual_balance_map );
	if ( $balance_match ) {
		foreach ( $expected_balance_map as $key => $expected ) {
			$actual = $actual_balance_map[ $key ];
			if ( (string) $expected['sku'] !== (string) $actual['sku'] || $money_minor( $expected['physical_qty'] ) !== $money_minor( $actual['physical_qty'] ) ) {
				$balance_match = false;
				break;
			}
		}
	}
	$check( 'location/variant identity and exact physical quantity preserved per balance row', $balance_match );
	$actual_physical_total = 0;
	foreach ( (array) $balance_rows as $row ) {
		$actual_physical_total += $money_minor( $row['physical_qty'] );
	}
	$check( 'global physical quantity reconciles exactly', $actual_physical_total === $money_minor( $snapshot['physical_total'] ), number_format( $actual_physical_total / 100, 2, '.', '' ) );

	$product_ids = array_values( array_map( 'intval', array_values( (array) ( $snapshot['variants'] ?? array() ) ) ) );
	$product_rows = array();
	if ( $product_ids ) {
		$product_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT variant_id,sku FROM {$tables['products']} WHERE variant_id IN (" . implode( ',', array_fill( 0, count( $product_ids ), '%d' ) ) . ') ORDER BY variant_id',
				$product_ids
			),
			ARRAY_A
		);
	}
	$expected_products = array();
	foreach ( (array) ( $snapshot['variants'] ?? array() ) as $sku => $variant_id ) {
		$expected_products[ (int) $variant_id ] = (string) $sku;
	}
	$actual_products = array();
	foreach ( (array) $product_rows as $row ) {
		$actual_products[ (int) $row['variant_id'] ] = (string) $row['sku'];
	}
	ksort( $expected_products );
	ksort( $actual_products );
	$check( 'Product Master immutable variant IDs still point to their original SKUs', $expected_products === $actual_products );

	$transaction_refs = array();
	foreach ( (array) ( $snapshot['transactions'] ?? array() ) as $row ) {
		$transaction_refs[] = (string) $row['reference_id'];
	}
	$transaction_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id,location_id,sku,variant_id,movement_type,quantity_signed,reference_type,reference_id,source_line_id,transaction_date,created_by FROM {$tables['transactions']} WHERE reference_type=%s AND reference_id IN (" . implode( ',', array_fill( 0, count( $transaction_refs ), '%s' ) ) . ') ORDER BY id',
			array_merge( array( 'UPGRADE_FIXTURE' ), $transaction_refs )
		),
		ARRAY_A
	);
	$transaction_match = is_array( $transaction_rows ) && count( $transaction_rows ) === count( (array) ( $snapshot['transactions'] ?? array() ) );
	if ( $transaction_match ) {
		$expected_by_id = array();
		foreach ( (array) $snapshot['transactions'] as $row ) {
			$expected_by_id[ (int) $row['id'] ] = $row;
		}
		foreach ( $transaction_rows as $row ) {
			$expected = $expected_by_id[ (int) $row['id'] ] ?? null;
			if ( ! is_array( $expected )
				|| (int) $row['location_id'] !== (int) $expected['location_id']
				|| (string) $row['sku'] !== (string) $expected['sku']
				|| (int) $row['variant_id'] !== (int) $expected['variant_id']
				|| (string) $row['movement_type'] !== (string) $expected['movement_type']
				|| $money_minor( $row['quantity_signed'] ) !== $money_minor( $expected['quantity_signed'] )
				|| (string) $row['source_line_id'] !== (string) $expected['source_line_id'] ) {
				$transaction_match = false;
				break;
			}
		}
	}
	$check( 'all original ledger transaction IDs, variant links and quantities preserved', $transaction_match );

	$requisition_id = 'UPG' . $suffix;
	$reservation_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id,location_id,sku,variant_id,requisition_id,quantity_reserved,status FROM {$tables['reservations']} WHERE requisition_id=%s ORDER BY id",
			$requisition_id
		),
		ARRAY_A
	);
	$reservation_match = is_array( $reservation_rows ) && count( $reservation_rows ) === count( (array) ( $snapshot['reservations'] ?? array() ) );
	if ( $reservation_match ) {
		$expected_reservations = array();
		foreach ( (array) $snapshot['reservations'] as $row ) {
			$expected_reservations[ (int) $row['id'] ] = $row;
		}
		foreach ( $reservation_rows as $row ) {
			$expected = $expected_reservations[ (int) $row['id'] ] ?? null;
			if ( ! is_array( $expected )
				|| (int) $row['location_id'] !== (int) $expected['location_id']
				|| (string) $row['sku'] !== (string) $expected['sku']
				|| (int) $row['variant_id'] !== (int) $expected['variant_id']
				|| $money_minor( $row['quantity_reserved'] ) !== $money_minor( $expected['quantity_reserved'] )
				|| (string) $row['status'] !== (string) $expected['status'] ) {
				$reservation_match = false;
				break;
			}
		}
	}
	$check( 'active reservation IDs, variant links and reserved quantities preserved', $reservation_match );

	$primary_rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",
			DB_NAME,
			$tables['balances']
		)
	);
	$nullable = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME=%s',
			DB_NAME,
			$tables['balances'],
			'variant_id'
		)
	);
	$check( 'stock_balances primary key remains location_id + immutable variant_id', array( 'location_id', 'variant_id' ) === $primary_rows, implode( ',', (array) $primary_rows ) );
	$check( 'stock_balances primary-key variant_id is physically NOT NULL', 'NO' === $nullable, (string) $nullable );

	$location_totals = array();
	foreach ( (array) $balance_rows as $row ) {
		$loc = (int) $row['location_id'];
		$location_totals[ $loc ] = ( $location_totals[ $loc ] ?? 0 ) + $money_minor( $row['physical_qty'] );
	}
	$expected_location_totals = array();
	foreach ( (array) ( $snapshot['balances'] ?? array() ) as $row ) {
		$loc = (int) $row['location_id'];
		$expected_location_totals[ $loc ] = ( $expected_location_totals[ $loc ] ?? 0 ) + $money_minor( $row['physical_qty'] );
	}
	ksort( $location_totals );
	ksort( $expected_location_totals );
	$check( 'physical stock reconciles independently for Central Warehouse and Gerji', $location_totals === $expected_location_totals );

	echo "RESULT PASS: populated legacy stock preserved through 16.2.13 -> 16.2.18 upgrade\n";
	exit( 0 );
} catch ( Throwable $e ) {
	fwrite( STDERR, 'RESULT FAIL: ' . $e->getMessage() . "\n" );
	exit( 1 );
}
