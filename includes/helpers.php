<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/** Добавляет HTML-обёртку вокруг блока WooCommerce.
  * @param string $before_hook Хук, где открыть обёртку.
  * @param string $after_hook  Хук, где закрыть обёртку.
  * @param string $class       CSS-класс обёртки.
  * @param int    $before_priority Приоритет открытия.
  * @param int    $after_priority  Приоритет закрытия.
  * @param string    $attributes  Прочие атрибуты тега.
  */
  function plnt_add_wrapper (
    $class,
    $before_hook,
    $before_priority,
    $after_hook,
    $after_priority,
    $attributes = ''
  ) {
    add_action($before_hook, function() use ($class, $attributes) {
      ?>
      <div class="<?php echo esc_attr($class); ?>" <?php echo $attributes; ?> >
      <?php
    }, $before_priority);

    add_action($after_hook, function() use ($class, $attributes) {
      ?>
      </div><!-- .<?php echo esc_attr($class); ?> -->
      <?php
    }, $after_priority);
  }
  
  function plnt_add_section(
    $class,
    $before_hook,
    $before_priority,
    $after_hook,
    $after_priority,
    $attributes = ''
  ) {
    add_action($before_hook, function() use ($class, $attributes) {
      ?>
      <section class="<?php echo esc_attr($class); ?>" <?php echo $attributes; ?>>
      <?php
    }, $before_priority);

    add_action($after_hook, function() use ($class) {
      ?>
      </section><!-- .<?php echo esc_attr($class); ?> -->
      <?php
    }, $after_priority);
  }


/**
 * Delivery configuration from the ACF Options page.
 * One ACF read per field per PHP request. No dependence on WooCommerce session.
 * Preserve intentional empty values (e.g. the free delivery threshold).
 *
 * Important: saved ACF options must be populated before removing Carbon fields.
 */
function plnt_delivery_option( $name, $default = null ) {
    static $cache = array();

    if ( array_key_exists( $name, $cache ) ) {
        return $cache[ $name ];
    }

    if ( ! function_exists( 'get_field' ) ) {
        return $default;
    }

    $value = get_field( $name, 'option' );
    $cache[ $name ] = $value === null ? $default : $value;

    return $cache[ $name ];
}


function plnt_get_delivery_interval_markups() {
    $fields = [
        '11:00 - 22:00' => 'interval_markup_1100_2200',
        '11:00 - 16:00' => 'interval_markup_1100_1600',
        '14:00 - 19:00' => 'interval_markup_1400_1900',
        '18:00 - 22:00' => 'interval_markup_1800_2200',
    ];
    $markups = [];

    foreach ( $fields as $interval => $field ) {
        $markup = plnt_delivery_option( $field );
        $markups[ $interval ] = is_numeric( $markup ) ? max( 0, (float) $markup ) : 0;
    }

    return $markups;
}

// Нормализация индивидуального интервала (в пределах одного дня).
function plnt_normalize_custom_delivery_interval($value) {
    if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*[-–—]\s*([01]\d|2[0-3]):([0-5]\d)$/uD', trim($value), $m)) return '';
    if ((int)$m[1]*60+(int)$m[2] >= (int)$m[3]*60+(int)$m[4]) return '';
    return "$m[1]:$m[2] - $m[3]:$m[4]";
}
