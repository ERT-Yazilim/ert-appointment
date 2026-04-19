<?php

declare(strict_types=1);

namespace ERTAppointment\Api\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use ERTAppointment\Domain\Department\Department;
use ERTAppointment\Domain\Department\DepartmentRepository;

/**
 * Admin REST endpoints for department management — Lite (read-only).
 *
 * Lite yalnızca listeleme (GET) sunar; oluşturma, güncelleme ve silme
 * işlemleri Pro'nun controller'ı tarafından karşılanır. Pro aktifken
 * container, Lite'ınkini Pro versiyonuyla override eder; böylece bu
 * dosya değiştirilmeden Pro CRUD route'ları devreye girer.
 *
 * Yani:
 *   • Lite only  → GET çalışır, POST/PUT/DELETE → 403
 *   • Pro active → tüm route'lar Pro controller'a yönlenir
 *
 * Routes:
 *   GET    /erta/v1/admin/departments       — Lite + Pro
 *   POST   /erta/v1/admin/departments       — Pro only (403 burada)
 *   PUT    /erta/v1/admin/departments/{id}  — Pro only (403 burada)
 *   DELETE /erta/v1/admin/departments/{id}  — Pro only (403 burada)
 */
final class AdminDepartmentApiController {

	public function __construct(
		private readonly DepartmentRepository $departments
	) {}

	// ── List — Lite + Pro ─────────────────────────────────────────────────────

	public function index( WP_REST_Request $request ): WP_REST_Response {
		$items = $this->departments->findAll( false );

		return new WP_REST_Response(
			array(
				'items' => array_map( fn( Department $d ) => $this->departmentRow( $d ), $items ),
				'total' => count( $items ),
			)
		);
	}

	// ── Write operations — Pro only ───────────────────────────────────────────

	public function create( WP_REST_Request $request ): WP_REST_Response {
		return $this->proRequired();
	}

	public function update( WP_REST_Request $request ): WP_REST_Response {
		return $this->proRequired();
	}

	public function delete( WP_REST_Request $request ): WP_REST_Response {
		return $this->proRequired();
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * @return array<string,mixed>
	 */
	private function departmentRow( Department $department ): array {
		return array_merge(
			array( 'id' => $department->id ),
			$department->toArray()
		);
	}

	private function proRequired(): WP_REST_Response {
		return new WP_REST_Response(
			array( 'error' => __( 'Department management requires the Pro add-on.', 'ert-appointment' ) ),
			403
		);
	}
}
