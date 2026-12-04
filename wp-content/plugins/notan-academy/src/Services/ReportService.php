<?php
/**
 * Notan Academy — SQL-Backed Reports & Safe Export Service (Phase 5)
 *
 * Implements all 13 operational, training, financial, SMS, and security reports
 * strictly derived from live SQL queries and repositories with permission gating,
 * date/sport/coach/class filtering, and formula-safe CSV export.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\AuditLogRepository;
use NotanAcademy\Security\PermissionService;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReportService {

	private $permissions;
	private $payments;
	private $audit_repo;

	public function __construct(
		PermissionService $permissions,
		PaymentService $payments,
		AuditLogRepository $audit_repo
	) {
		$this->permissions = $permissions;
		$this->payments    = $payments;
		$this->audit_repo  = $audit_repo;
	}

	/**
	 * Registry of all 13 supported reports with required permissions.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_report_catalog() {
		return array(
			'athletes_overview'         => array( 'title' => 'نمای کلی ورزشکاران', 'group' => 'people', 'cap' => 'notan_view_athletes_basic' ),
			'athlete_progress'          => array( 'title' => 'پیشرفت برنامه‌های تمرینی', 'group' => 'training', 'cap' => 'notan_manage_all_athletes' ),
			'weekly_reports_compliance' => array( 'title' => 'انضباط گزارش‌های هفتگی', 'group' => 'training', 'cap' => 'notan_manage_all_athletes' ),
			'coaches_workload'          => array( 'title' => 'ظرفیت و بار کاری مربیان', 'group' => 'people', 'cap' => 'notan_manage_coaches' ),
			'classes_attendance'        => array( 'title' => 'گزارش حضوروغیاب کلاس‌ها', 'group' => 'classes', 'cap' => 'notan_manage_class_attendance' ),
			'courses_overview'          => array( 'title' => 'وضعیت دوره‌های آموزشی بومی', 'group' => 'classes', 'cap' => 'notan_view_classes' ),
			'course_attendance'         => array( 'title' => 'گزارش حضوروغیاب دوره‌ها', 'group' => 'classes', 'cap' => 'notan_manage_class_attendance' ),
			'session_balances'          => array( 'title' => 'مانده جلسات ورزشکاران', 'group' => 'classes', 'cap' => 'notan_manage_class_attendance' ),
			'active_subscriptions'      => array( 'title' => 'اشتراک‌های فعال و دوره تنفس', 'group' => 'subscriptions', 'cap' => 'notan_manage_subscriptions' ),
			'expiring_subscriptions'    => array( 'title' => 'اشتراک‌های در شرف انقضا', 'group' => 'subscriptions', 'cap' => 'notan_manage_subscriptions' ),
			'revenue_summary'           => array( 'title' => 'خلاصه درآمد خالص و مالی', 'group' => 'finance', 'cap' => 'notan_view_financial_reports' ),
			'payments_ledger'           => array( 'title' => 'دفتر کل پرداخت‌ها و فاکتورها', 'group' => 'finance', 'cap' => 'notan_view_financial_reports' ),
			'refunds_and_cancellations' => array( 'title' => 'گزارش استردادها و لغو سفارش', 'group' => 'finance', 'cap' => 'notan_view_financial_reports' ),
			'sms_and_notifications'     => array( 'title' => 'عملکرد پیامک و اعلان‌ها', 'group' => 'comms', 'cap' => 'notan_manage_sms' ),
			'security_audit'            => array( 'title' => 'گزارش ممیزی و رویدادهای امنیتی', 'group' => 'security', 'cap' => 'notan_view_audit_logs' ),
		);
	}

	/**
	 * Run a report by key with strict authorization & filters.
	 *
	 * @param string               $report_key Report key.
	 * @param array<string, mixed> $filters    Optional filters: from_date, to_date, sport_id, coach_user_id, class_id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function generate( $report_key, array $filters = array() ) {
		$report_key = sanitize_key( (string) $report_key );
		$catalog    = self::get_report_catalog();
		if ( ! isset( $catalog[ $report_key ] ) ) {
			return new WP_Error( 'unknown_report', __( 'گزارش درخواستی یافت نشد.', 'notan-academy' ) );
		}

		$actor_id = get_current_user_id();
		$req_cap  = $catalog[ $report_key ]['cap'];
		if ( ! $this->permissions->has_cap( $actor_id, $req_cap ) && ! $this->permissions->has_cap( $actor_id, 'manage_options' ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده این گزارش را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$from = ! empty( $filters['from_date'] ) ? sanitize_text_field( (string) $filters['from_date'] ) : '';
		$to   = ! empty( $filters['to_date'] ) ? sanitize_text_field( (string) $filters['to_date'] ) : '';

		switch ( $report_key ) {
			case 'athletes_overview':
				return $this->report_athletes_overview( $filters );
			case 'athlete_progress':
				return $this->report_athlete_progress();
			case 'weekly_reports_compliance':
				return $this->report_weekly_compliance();
			case 'coaches_workload':
				return $this->report_coaches_workload();
			case 'classes_attendance':
				return $this->report_classes_attendance( $from, $to );
			case 'courses_overview':
				return $this->report_courses_overview();
			case 'course_attendance':
				return $this->report_course_attendance( $from, $to );
			case 'session_balances':
				return $this->report_session_balances();
			case 'active_subscriptions':
				return $this->report_subscriptions_by_status( array( 'active' ), $from, $to );
			case 'expiring_subscriptions':
				return $this->report_expiring_subscriptions();
			case 'revenue_summary':
				return $this->report_revenue_summary( $from, $to );
			case 'payments_ledger':
				return $this->report_payments_ledger( $from, $to );
			case 'refunds_and_cancellations':
				return $this->report_refunds( $from, $to );
			case 'sms_and_notifications':
				return $this->report_sms_summary( $from, $to );
			case 'security_audit':
				return $this->report_security_audit();
		}

		return array( 'columns' => array(), 'rows' => array() );
	}

	/**
	 * Build formula-safe UTF-8 CSV content for a report.
	 *
	 * @param string               $report_key Report key.
	 * @param array<string, mixed> $filters    Filters.
	 * @return string|WP_Error
	 */
	public function export_csv( $report_key, array $filters = array() ) {
		$actor_id = get_current_user_id();
		$catalog  = self::get_report_catalog();
		if ( ! isset( $catalog[ $report_key ] ) ) {
			return new WP_Error( 'unknown_report', __( 'گزارش یافت نشد.', 'notan-academy' ) );
		}
		if ( 'finance' === $catalog[ $report_key ]['group']
			&& ! $this->permissions->has_cap( $actor_id, 'notan_export_financial_reports' )
			&& ! $this->permissions->has_cap( $actor_id, 'manage_options' ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز خروجی CSV گزارش مالی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$data = $this->generate( $report_key, $filters );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$columns = isset( $data['columns'] ) ? (array) $data['columns'] : array();
		$rows    = isset( $data['rows'] ) ? (array) $data['rows'] : array();
		$lines   = array();

		$lines[] = implode( ',', array_map( array( $this, 'csv_cell' ), array_values( $columns ) ) );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( array_keys( $columns ) as $ckey ) {
				$line[] = $this->csv_cell( isset( $row[ $ckey ] ) ? (string) $row[ $ckey ] : '' );
			}
			$lines[] = implode( ',', $line );
		}

		return "\xEF\xBB\xBF" . implode( "\r\n", $lines );
	}

	private function csv_cell( $val ) {
		$val = (string) $val;
		if ( '' !== $val && in_array( $val[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$val = "'" . $val;
		}
		return '"' . str_replace( '"', '""', $val ) . '"';
	}

	private function table_exists( $table_name ) {
		global $wpdb;
		return ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
	}

	private function get_table_columns( $table_name ) {
		global $wpdb;
		if ( ! $this->table_exists( $table_name ) ) {
			return array();
		}
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $cols ) ? $cols : array();
	}

	private function report_athletes_overview( array $filters ) {
		global $wpdb;
		$t       = Notan_Academy_Schema::table( 'athletes' );
		$columns = array(
			'id'           => 'شناسه',
			'member_code'  => 'کد عضویت',
			'display_name' => 'نام ورزشکار',
			'mobile'       => 'موبایل',
			'status'       => 'وضعیت',
			'created_at'   => 'تاریخ ثبت',
		);
		if ( ! $this->table_exists( $t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$cols       = $this->get_table_columns( $t );
		$status_sql = in_array( 'status', $cols, true ) ? 'a.status' : "'active' AS status";
		$users      = $wpdb->users;
		$where      = array( '1 = 1' );
		$args       = array();
		if ( ! empty( $filters['coach_user_id'] ) ) {
			$where[] = 'a.coach_user_id = %d';
			$args[]  = absint( $filters['coach_user_id'] );
		}
		$sql  = "SELECT a.id, a.member_code, u.display_name, a.mobile, {$status_sql}, a.created_at FROM {$t} a LEFT JOIN {$users} u ON a.user_id = u.ID WHERE " . implode( ' AND ', $where ) . ' ORDER BY a.id DESC LIMIT 500';
		$rows = empty( $args ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_athlete_progress() {
		global $wpdb;
		$a_t     = Notan_Academy_Schema::table( 'athlete_assignments' );
		$p_t     = Notan_Academy_Schema::table( 'training_plans' );
		$columns = array(
			'id'                 => 'شناسه',
			'athlete_name'       => 'ورزشکار',
			'program_title'      => 'عنوان برنامه',
			'program_type'       => 'نوع',
			'remaining_sessions' => 'جلسات باقیمانده',
			'status'             => 'وضعیت',
			'start_date'         => 'تاریخ شروع',
		);
		if ( ! $this->table_exists( $a_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$cols       = $this->get_table_columns( $a_t );
		$start_sql  = in_array( 'start_date', $cols, true ) ? 'COALESCE(aa.start_date, DATE(aa.assigned_at)) AS start_date' : 'DATE(aa.assigned_at) AS start_date';
		$plan_join  = $this->table_exists( $p_t ) ? "LEFT JOIN {$p_t} tp ON aa.plan_id = tp.id" : '';
		$plan_title = $this->table_exists( $p_t ) ? 'tp.title AS program_title' : "'' AS program_title";
		$u_t        = $wpdb->users;

		$rows = $wpdb->get_results(
			"SELECT aa.id, u.display_name AS athlete_name, {$plan_title}, aa.training_type AS program_type, aa.remaining_sessions, aa.status, {$start_sql}
			 FROM {$a_t} aa
			 LEFT JOIN {$u_t} u ON aa.user_id = u.ID
			 {$plan_join}
			 ORDER BY aa.id DESC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_weekly_compliance() {
		global $wpdb;
		$wr_t    = Notan_Academy_Schema::table( 'weekly_reports' );
		$wk_t    = Notan_Academy_Schema::table( 'plan_weeks' );
		$columns = array(
			'id'           => 'شناسه',
			'athlete_name' => 'ورزشکار',
			'week_number'  => 'هفته',
			'status'       => 'وضعیت بررسی',
			'submitted_at' => 'زمان ثبت',
			'reviewed_at'  => 'زمان بازخورد مربی',
		);
		if ( ! $this->table_exists( $wr_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t       = $wpdb->users;
		$week_join = $this->table_exists( $wk_t ) ? "LEFT JOIN {$wk_t} w ON r.week_id = w.id" : '';
		$week_col  = $this->table_exists( $wk_t ) ? 'COALESCE(w.week_number, r.week_id) AS week_number' : 'r.week_id AS week_number';

		$rows = $wpdb->get_results(
			"SELECT r.id, u.display_name AS athlete_name, {$week_col},
				CASE WHEN r.replied_at IS NOT NULL OR (r.coach_reply IS NOT NULL AND r.coach_reply != '') THEN 'reviewed' ELSE 'pending' END AS status,
				r.created_at AS submitted_at, r.replied_at AS reviewed_at
			 FROM {$wr_t} r
			 LEFT JOIN {$u_t} u ON r.user_id = u.ID
			 {$week_join}
			 ORDER BY r.id DESC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_coaches_workload() {
		global $wpdb;
		$c_t     = Notan_Academy_Schema::table( 'coaches' );
		$a_t     = Notan_Academy_Schema::table( 'athlete_assignments' );
		$cl_t    = Notan_Academy_Schema::table( 'classes' );
		$columns = array(
			'id'              => 'شناسه',
			'full_name'       => 'نام مربی',
			'specialty'       => 'تخصص',
			'active_athletes' => 'شاگردان فعال',
			'classes_count'   => 'کلاس‌ها',
			'status'          => 'وضعیت',
		);
		if ( ! $this->table_exists( $c_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$cols        = $this->get_table_columns( $c_t );
		$status_sql  = in_array( 'status', $cols, true ) ? 'c.status' : "CASE WHEN c.is_active = 1 THEN 'active' ELSE 'inactive' END AS status";
		$assign_sub  = $this->table_exists( $a_t ) ? "(SELECT COUNT(*) FROM {$a_t} aa WHERE aa.coach_user_id = c.user_id AND aa.status = 'active')" : '0';
		$classes_sub = $this->table_exists( $cl_t ) ? "(SELECT COUNT(*) FROM {$cl_t} cl WHERE cl.coach_user_id = c.user_id AND cl.status != 'archived')" : '0';

		$rows = $wpdb->get_results(
			"SELECT c.id, c.full_name, c.specialty, {$status_sql},
				{$assign_sub} AS active_athletes,
				{$classes_sub} AS classes_count
			 FROM {$c_t} c
			 ORDER BY active_athletes DESC, c.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_classes_attendance( $from, $to ) {
		global $wpdb;
		$att_t   = Notan_Academy_Schema::table( 'attendance' );
		$cls_t   = Notan_Academy_Schema::table( 'classes' );
		$columns = array(
			'id'           => 'شناسه',
			'athlete_name' => 'ورزشکار',
			'class_title'  => 'کلاس',
			'session_date' => 'تاریخ جلسه',
			'status'       => 'وضعیت حضور',
			'notes'        => 'یادداشت',
		);
		if ( ! $this->table_exists( $att_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t      = $wpdb->users;
		$cls_join = $this->table_exists( $cls_t ) ? "LEFT JOIN {$cls_t} c ON att.class_id = c.id" : '';
		$cls_col  = $this->table_exists( $cls_t ) ? 'c.title AS class_title' : "'' AS class_title";
		$where    = array( '1 = 1' );
		$params   = array();
		if ( '' !== $from ) {
			$where[]  = 'att.session_date >= %s';
			$params[] = $from;
		}
		if ( '' !== $to ) {
			$where[]  = 'att.session_date <= %s';
			$params[] = $to;
		}
		$sql  = "SELECT att.id, u.display_name AS athlete_name, {$cls_col}, att.session_date, att.status, att.notes
			FROM {$att_t} att
			LEFT JOIN {$u_t} u ON att.athlete_user_id = u.ID
			{$cls_join}
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY att.id DESC LIMIT 500';
		$rows = empty( $params ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_courses_overview() {
		global $wpdb;
		$c_t     = Notan_Academy_Schema::table( 'courses' );
		$enr_t   = Notan_Academy_Schema::table( 'course_enrollments' );
		$ses_t   = Notan_Academy_Schema::table( 'course_sessions' );
		$columns = array(
			'id'             => 'شناسه',
			'title'          => 'عنوان دوره',
			'category'       => 'دسته‌بندی',
			'course_type'    => 'نوع برگزاری',
			'coach_name'     => 'مدرس / مربی',
			'sessions_count' => 'تعداد جلسات',
			'enrolled_count' => 'ثبت‌نام فعال',
			'capacity'       => 'ظرفیت',
			'status'         => 'وضعیت',
		);
		if ( ! $this->table_exists( $c_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t     = $wpdb->users;
		$enr_sub = $this->table_exists( $enr_t ) ? "(SELECT COUNT(*) FROM {$enr_t} e WHERE e.course_id = c.id AND e.status IN ('active','pending','completed'))" : '0';
		$ses_sub = $this->table_exists( $ses_t ) ? "(SELECT COUNT(*) FROM {$ses_t} s WHERE s.course_id = c.id AND s.status = 'active')" : '0';

		$rows = $wpdb->get_results(
			"SELECT c.id, c.title, c.category, c.course_type, COALESCE(u.display_name, '') AS coach_name,
				{$ses_sub} AS sessions_count,
				{$enr_sub} AS enrolled_count,
				c.capacity, c.status
			 FROM {$c_t} c
			 LEFT JOIN {$u_t} u ON c.coach_user_id = u.ID
			 ORDER BY c.id DESC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_course_attendance( $from, $to ) {
		global $wpdb;
		$att_t   = Notan_Academy_Schema::table( 'attendance' );
		$c_t     = Notan_Academy_Schema::table( 'courses' );
		$columns = array(
			'id'           => 'شناسه',
			'athlete_name' => 'ورزشکار',
			'course_title' => 'دوره آموزشی',
			'session_date' => 'تاریخ جلسه',
			'status'       => 'وضعیت حضور',
			'notes'        => 'یادداشت',
		);
		if ( ! $this->table_exists( $att_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$att_cols = $this->get_table_columns( $att_t );
		if ( ! in_array( 'course_id', $att_cols, true ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t      = $wpdb->users;
		$crs_join = $this->table_exists( $c_t ) ? "LEFT JOIN {$c_t} co ON att.course_id = co.id" : '';
		$crs_col  = $this->table_exists( $c_t ) ? 'co.title AS course_title' : "'' AS course_title";
		$where    = array( 'att.course_id > 0' );
		$params   = array();
		if ( '' !== $from ) {
			$where[]  = 'att.session_date >= %s';
			$params[] = $from;
		}
		if ( '' !== $to ) {
			$where[]  = 'att.session_date <= %s';
			$params[] = $to;
		}
		$sql  = "SELECT att.id, u.display_name AS athlete_name, {$crs_col}, att.session_date, att.status, att.notes
			FROM {$att_t} att
			LEFT JOIN {$u_t} u ON att.athlete_user_id = u.ID
			{$crs_join}
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY att.id DESC LIMIT 500';
		$rows = empty( $params ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_session_balances() {
		global $wpdb;
		$a_t     = Notan_Academy_Schema::table( 'athlete_assignments' );
		$columns = array(
			'id'                 => 'شناسه',
			'athlete_name'       => 'ورزشکار',
			'program_type'       => 'نوع',
			'total_sessions'     => 'کل جلسات',
			'remaining_sessions' => 'باقیمانده',
			'last_checkin_at'    => 'آخرین حضور',
		);
		if ( ! $this->table_exists( $a_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t  = $wpdb->users;
		$rows = $wpdb->get_results(
			"SELECT aa.id, u.display_name AS athlete_name, aa.training_type AS program_type, aa.total_sessions, aa.remaining_sessions, aa.last_checkin_at
			 FROM {$a_t} aa
			 LEFT JOIN {$u_t} u ON aa.user_id = u.ID
			 WHERE aa.total_sessions > 0
			 ORDER BY aa.remaining_sessions ASC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_subscriptions_by_status( array $statuses, $from, $to ) {
		global $wpdb;
		$sub_t   = Notan_Academy_Schema::table( 'subscriptions' );
		$columns = array(
			'id'           => 'شناسه',
			'athlete_name' => 'ورزشکار',
			'plan_title'   => 'پلن اشتراک',
			'start_date'   => 'شروع',
			'expiry_date'  => 'انقضا',
			'status'       => 'وضعیت',
			'source'       => 'منبع',
		);
		if ( ! $this->table_exists( $sub_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t    = $wpdb->users;
		$ph     = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$where  = array( "s.status IN ({$ph})" );
		$params = $statuses;
		if ( '' !== $from ) {
			$where[]  = 's.created_at >= %s';
			$params[] = $from . ' 00:00:00';
		}
		if ( '' !== $to ) {
			$where[]  = 's.created_at <= %s';
			$params[] = $to . ' 23:59:59';
		}
		$where_sql = implode( ' AND ', $where );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.id, u.display_name AS athlete_name, s.plan_title, s.start_date, s.expiry_date, s.status, s.source
				 FROM {$sub_t} s
				 LEFT JOIN {$u_t} u ON s.user_id = u.ID
				 WHERE {$where_sql}
				 ORDER BY s.id DESC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params
			),
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_expiring_subscriptions() {
		global $wpdb;
		$sub_t   = Notan_Academy_Schema::table( 'subscriptions' );
		$columns = array(
			'id'           => 'شناسه',
			'athlete_name' => 'ورزشکار',
			'plan_title'   => 'پلن',
			'expiry_date'  => 'تاریخ انقضا',
			'status'       => 'وضعیت',
		);
		if ( ! $this->table_exists( $sub_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$u_t    = $wpdb->users;
		$today  = wp_date( 'Y-m-d' );
		$window = gmdate( 'Y-m-d', strtotime( $today . ' +14 days' ) );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.id, u.display_name AS athlete_name, s.plan_title, s.expiry_date, s.status
				 FROM {$sub_t} s
				 LEFT JOIN {$u_t} u ON s.user_id = u.ID
				 WHERE s.status = 'active' AND s.expiry_date BETWEEN %s AND %s
				 ORDER BY s.expiry_date ASC LIMIT 300", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$today,
				$window
			),
			ARRAY_A
		);
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_revenue_summary( $from, $to ) {
		$summary = $this->payments->calculate_financial_summary( $from, $to );
		return array(
			'columns' => array(
				'metric' => 'شاخص مالی',
				'value'  => 'مقدار (تومان / تعداد)',
			),
			'rows' => array(
				array( 'metric' => 'تعداد تراکنش‌ها', 'value' => (string) $summary['transactions_count'] ),
				array( 'metric' => 'فروش ناخالص (تومان)', 'value' => (string) $summary['gross_toman'] ),
				array( 'metric' => 'تخفیف‌ها (تومان)', 'value' => (string) $summary['discounts_toman'] ),
				array( 'metric' => 'مالیات (تومان)', 'value' => (string) $summary['taxes_toman'] ),
				array( 'metric' => 'مستردشده (تومان)', 'value' => (string) $summary['refunds_toman'] ),
				array( 'metric' => 'لغوشده (تومان)', 'value' => (string) $summary['cancelled_toman'] ),
				array( 'metric' => 'درآمد خالص (تومان)', 'value' => (string) $summary['net_revenue_toman'] ),
			),
			'summary' => $summary,
		);
	}

	private function report_payments_ledger( $from, $to ) {
		$rows = $this->payments->list_payments(
			array(
				'from_date' => $from,
				'to_date'   => $to,
				'limit'     => 500,
			)
		);
		return array(
			'columns' => array(
				'invoice_ref'    => 'شماره فاکتور',
				'display_name'   => 'کاربر',
				'amount_toman'   => 'مبلغ (تومان)',
				'payment_method' => 'روش پرداخت',
				'status'         => 'وضعیت',
				'paid_at'        => 'تاریخ پرداخت',
			),
			'rows' => $rows,
		);
	}

	private function report_refunds( $from, $to ) {
		$all  = $this->payments->list_payments( array( 'from_date' => $from, 'to_date' => $to, 'limit' => 500 ) );
		$rows = array();
		foreach ( $all as $r ) {
			if ( in_array( (string) ( $r['status'] ?? '' ), array( 'refunded', 'partially_refunded', 'cancelled' ), true ) ) {
				$rows[] = $r;
			}
		}
		return array(
			'columns' => array(
				'invoice_ref'         => 'فاکتور',
				'display_name'        => 'کاربر',
				'amount_toman'        => 'مبلغ اصلی',
				'refund_amount_toman' => 'مبلغ استرداد',
				'status'              => 'وضعیت',
				'refunded_at'         => 'تاریخ',
			),
			'rows' => $rows,
		);
	}

	private function report_sms_summary( $from, $to ) {
		global $wpdb;
		$sms_t   = Notan_Academy_Schema::table( 'sms_logs' );
		$columns = array(
			'id'           => 'شناسه',
			'phone'        => 'شماره',
			'event_key'    => 'رویداد',
			'provider_key' => 'سرویس‌دهنده',
			'status'       => 'وضعیت',
			'created_at'   => 'زمان ارسال',
		);
		if ( ! $this->table_exists( $sms_t ) ) {
			return array( 'columns' => $columns, 'rows' => array() );
		}

		$where  = array( '1 = 1' );
		$params = array();
		if ( '' !== $from ) {
			$where[]  = 'created_at >= %s';
			$params[] = $from . ' 00:00:00';
		}
		if ( '' !== $to ) {
			$where[]  = 'created_at <= %s';
			$params[] = $to . ' 23:59:59';
		}
		$sql  = "SELECT id, phone, event_key, provider_key, status, created_at FROM {$sms_t} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT 300';
		$rows = empty( $params ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'columns' => $columns,
			'rows'    => is_array( $rows ) ? $rows : array(),
		);
	}

	private function report_security_audit() {
		$rows = array();
		foreach ( $this->audit_repo->list_recent( 200 ) as $item ) {
			$rows[] = (array) $item;
		}
		return array(
			'columns' => array(
				'id'            => 'شناسه',
				'actor_user_id' => 'کاربر',
				'actor_role'    => 'نقش',
				'action'        => 'عملیات',
				'target_type'   => 'بخش',
				'severity'      => 'سطح',
				'created_at'    => 'زمان',
			),
			'rows' => $rows,
		);
	}
}
