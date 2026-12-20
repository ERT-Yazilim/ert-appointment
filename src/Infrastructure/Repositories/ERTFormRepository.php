<?php

declare(strict_types=1);

namespace ERTAppointment\Infrastructure\Repositories;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- repository reads and writes the plugin's own forms table.

use RuntimeException;
use ERTAppointment\Domain\Form\Form;
use ERTAppointment\Domain\Form\FormRepository;

/**
 * WordPress / wpdb implementation of FormRepository.
 */
final class ERTFormRepository implements FormRepository {

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'erta_forms';
	}

	public function all(): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY is_active DESC, id ASC', $this->table() ),
			ARRAY_A
		);

		return array_map( static fn( array $row ): Form => Form::fromRow( $row ), (array) $rows );
	}

	public function findDefault(): ?Form {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE is_active = 1 ORDER BY id ASC LIMIT 1', $this->table() ),
			ARRAY_A
		);

		return $row ? Form::fromRow( $row ) : null;
	}

	public function findById( int $id ): ?Form {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ),
			ARRAY_A
		);

		return $row ? Form::fromRow( $row ) : null;
	}

	public function save( Form $form ): Form {
		global $wpdb;

		$id = (int) $form->id;
		if ( $id > 0 ) {
			$wpdb->update( $this->table(), $form->toArray(), array( 'id' => $id ) );
		} else {
			$wpdb->insert( $this->table(), $form->toArray() );
			$id = (int) $wpdb->insert_id;
		}

		$saved = $this->findById( $id );
		if ( $saved === null ) {
			throw new RuntimeException( esc_html__( 'The form could not be saved.', 'ert-appointment' ) );
		}

		return $saved;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), array( 'id' => $id ) );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
