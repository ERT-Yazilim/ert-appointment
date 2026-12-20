<?php

declare(strict_types=1);

namespace ERTAppointment\Infrastructure\Repositories;

defined( 'ABSPATH' ) || exit;

use function sanitize_key;
use function esc_html__;
use const ARRAY_A;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- repository performs intentional reads on plugin-owned custom tables.

use DateTimeImmutable;
use RuntimeException;
use ERTAppointment\Domain\Appointment\Appointment;
use ERTAppointment\Domain\Appointment\AppointmentRepository;

/**
 * WordPress / wpdb implementation of AppointmentRepository.
 */
final class ERTAppointmentRepository implements AppointmentRepository {

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'erta_appointments';
	}

	// -------------------------------------------------------------------------
	// Reads
	// -------------------------------------------------------------------------

	public function findById( int $id ): ?Appointment {
		global $wpdb;
		$table = $this->table();

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ),
			ARRAY_A
		);

		return $row ? Appointment::fromRow( $row ) : null;
	}

	public function findOrFail( int $id ): Appointment {
		$appointment = $this->findById( $id );

		if ( $appointment === null ) {
			throw new RuntimeException( esc_html__( 'Appointment not found.', 'ert-appointment' ) );
		}

		return $appointment;
	}

	public function findBookedBlocks( DateTimeImmutable $date ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, start_datetime, end_datetime FROM %i
				 WHERE start_datetime >= %s
				   AND start_datetime < %s
				   AND status NOT IN (\'cancelled\', \'rescheduled\', \'no_show\')
				 ORDER BY start_datetime ASC',
				$this->table(),
				$date->format( 'Y-m-d 00:00:00' ),
				$date->modify( '+1 day' )->format( 'Y-m-d 00:00:00' )
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'id'    => (int) $row['id'],
				'start' => new DateTimeImmutable( $row['start_datetime'] ),
				'end'   => new DateTimeImmutable( $row['end_datetime'] ),
			),
			$rows ?: array()
		);
	}

	public function findByCustomerUserId( int $userId ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE customer_user_id = %d ORDER BY start_datetime DESC',
				$this->table(),
				$userId
			),
			ARRAY_A
		);

		return array_map( static fn( array $row ): Appointment => Appointment::fromRow( $row ), $rows ?: array() );
	}

	public function paginate( int $page, int $perPage, array $filters = array() ): array {
		global $wpdb;
		$table  = $this->table();
		$offset = ( $page - 1 ) * $perPage;

		$statusList = array_values( array_map( 'sanitize_key', (array) ( $filters['status'] ?? array() ) ) );
		$dateFrom   = (string) ( $filters['date_from'] ?? '' );
		$dateTo     = (string) ( $filters['date_to'] ?? '' );
		$search     = (string) ( $filters['search'] ?? '' );
		$orderByRaw = (string) ( $filters['order_by'] ?? 'start_datetime' );
		$orderRaw   = (string) ( $filters['order'] ?? 'desc' );

		$like = $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		$statusList                          = array_pad( array_slice( $statusList, 0, 3 ), 3, '' );
		list( $status1, $status2, $status3 ) = $statusList;

		$allowedOrderBy = array( 'start_datetime', 'created_at', 'id' );
		$orderBy        = in_array( $orderByRaw, $allowedOrderBy, true ) ? $orderByRaw : 'start_datetime';
		$orderDir       = strtoupper( $orderRaw ) === 'ASC' ? 'ASC' : 'DESC';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
				AND (%s = %s OR start_datetime >= %s)
				AND (%s = %s OR start_datetime <= %s)
				AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)',
				$table,
				$status1,
				'',
				$status1,
				$status2,
				$status3,
				$dateFrom,
				'',
				$dateFrom,
				$dateTo,
				'',
				$dateTo,
				$search,
				'',
				$like,
				$like
			)
		);

		if ( $orderBy === 'start_datetime' && $orderDir === 'ASC' ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY start_datetime ASC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		} elseif ( $orderBy === 'start_datetime' && $orderDir === 'DESC' ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY start_datetime DESC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		} elseif ( $orderBy === 'created_at' && $orderDir === 'ASC' ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY created_at ASC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		} elseif ( $orderBy === 'created_at' && $orderDir === 'DESC' ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY created_at DESC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		} elseif ( $orderBy === 'id' && $orderDir === 'ASC' ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY id ASC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i
					WHERE (%s = %s OR status = %s OR status = %s OR status = %s)
					AND (%s = %s OR start_datetime >= %s)
					AND (%s = %s OR start_datetime <= %s)
					AND (%s = %s OR customer_name LIKE %s OR customer_email LIKE %s)
					ORDER BY id DESC
					LIMIT %d OFFSET %d',
					$table,
					$status1,
					'',
					$status1,
					$status2,
					$status3,
					$dateFrom,
					'',
					$dateFrom,
					$dateTo,
					'',
					$dateTo,
					$search,
					'',
					$like,
					$like,
					$perPage,
					$offset
				),
				ARRAY_A
			);
		}

		return array(
			'items' => array_map( fn( $row ) => Appointment::fromRow( $row ), $rows ),
			'total' => $total,
		);
	}

	// -------------------------------------------------------------------------
	// Writes
	// -------------------------------------------------------------------------

	public function save( Appointment $appointment ): Appointment {
		global $wpdb;
		$data = $appointment->toArray();

		if ( $appointment->id === null ) {
			/**
			 * Filters the database row of a new appointment, so an add-on that
			 * keeps its own columns can store them together with the row.
			 *
			 * @param array<string, mixed> $data        Column => value.
			 * @param Appointment          $appointment The appointment being saved (id is null).
			 */
			$data = (array) apply_filters( 'erta_appointment_insert_data', $data, $appointment );

			$wpdb->insert( $this->table(), $data );
			$id = (int) $wpdb->insert_id;

			if ( $id === 0 ) {
				throw new RuntimeException(
					esc_html__( 'Failed to save appointment to database.', 'ert-appointment' )
				);
			}

			return $this->findOrFail( $id );
		}

		$wpdb->update( $this->table(), $data, array( 'id' => $appointment->id ) );

		return $this->findOrFail( $appointment->id );
	}

	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), array( 'id' => $id ) );
	}

	// -------------------------------------------------------------------------
	// Query builder helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns confirmed appointments whose reminder is due within the given window.
	 *
	 * Deduplication: skips appointments for which the given event has already
	 * been logged in erta_notification_logs (sent or failed — both count).
	 *
	 * @param int    $windowFromMinutes  Lower bound — minutes from now until start (inclusive).
	 * @param int    $windowToMinutes    Upper bound — minutes from now until start (inclusive).
	 * @param string $notificationEvent  e.g. 'appointment_reminder_24h'.
	 * @return list<Appointment>
	 */
	public function findDueReminders(
		int $windowFromMinutes,
		int $windowToMinutes,
		string $notificationEvent
	): array {
		global $wpdb;
		$table = $this->table();
		$logs  = $wpdb->prefix . 'erta_notification_logs';

		// Appointments are stored in the site's wall-clock time.
		$now         = new DateTimeImmutable( (string) current_time( 'mysql' ) );
		$windowStart = $now->modify( "+{$windowFromMinutes} minutes" )->format( 'Y-m-d H:i:s' );
		$windowEnd   = $now->modify( "+{$windowToMinutes} minutes" )->format( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional cron read on plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.* FROM %i a
				 WHERE a.status = \'confirmed\'
				   AND a.start_datetime >= %s
				   AND a.start_datetime <= %s
				   AND NOT EXISTS (
						SELECT 1 FROM %i l
						 WHERE l.appointment_id = a.id
						   AND l.event_type = %s
				   )
				 ORDER BY a.start_datetime ASC
				 LIMIT 200',
				$table,
				$windowStart,
				$windowEnd,
				$logs,
				$notificationEvent
			),
			ARRAY_A
		);

		return array_map( fn( $row ) => Appointment::fromRow( $row ), $rows ?: array() );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
