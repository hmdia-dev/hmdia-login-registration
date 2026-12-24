<?php
/**
 * Optional settings shared by registration and contact fields.
 */
defined( 'ABSPATH' ) || exit;

final class HMDIA_Field_Rules {
	private static function text( $value, $limit, $multiline = false ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit, 'UTF-8' ) : implode( '', array_slice( preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY ) ?: array(), 0, $limit ) );
	}

	private static function values( $items, $domains = false ) {
		$items = is_string( $items ) ? preg_split( '/[\s,;]+/', $items ) : $items;
		$result = array();
		foreach ( is_array( $items ) ? array_slice( $items, 0, 300 ) : array() as $item ) {
			$item = trim( self::text( $item, 253 ) );
			if ( $domains ) {
				$item = ltrim( strtolower( $item ), '@' );
				if ( ! filter_var( $item, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) || false === strpos( $item, '.' ) ) {
					continue;
				}
			} else {
				$item = strtoupper( $item );
				if ( ! isset( HMDIA_Registration_Registration_Fields::countries()[ $item ] ) ) {
					continue;
				}
			}
			$result[] = $item;
		}
		return array_values( array_unique( $result ) );
	}

	public static function metadata( $field, $type, $options ) {
		if ( 'file' === $type ) {
			$uploads = HMDIA_Field_Uploads::sanitize( $field['upload_rules'] ?? array() );
			return $uploads !== HMDIA_Field_Uploads::sanitize( array() ) ? array( 'upload_rules' => $uploads ) : array();
		}
		$raw = $field['rules'] ?? array();
		if ( is_string( $raw ) && strlen( $raw ) <= 100000 ) {
			$raw = json_decode( $raw, true, 8 );
		}
		if ( ! is_array( $raw ) || ! $raw ) {
			return array();
		}
		$rules = array();
		$flags = array(
			'text'        => array( 'counter' ),
			'textarea'    => array( 'counter', 'auto_height' ),
			'email'       => array( 'confirm' ),
			'url'         => array( 'https' ),
			'country'     => array( 'hide_flags' ),
			'phone'       => array( 'hide_flags' ),
			'tel'         => array( 'hide_flags' ),
			'date'        => array( 'no_past', 'no_future' ),
			'datetime'    => array( 'no_past', 'no_future' ),
			'multiselect' => array( 'select_all' ),
			'checkbox'    => array( 'select_all' ),
		);
		foreach ( $flags[ $type ] ?? array() as $key ) {
			if ( ! empty( $raw[ $key ] ) && ( 'select_all' !== $key || $options ) ) {
				$rules[ $key ] = 1;
			}
		}
		$limits = array();
		switch ( $type ) {
			case 'hidden':
				$source = $raw['source'] ?? '';
				if ( in_array( $source, array( 'referrer', 'page_url', 'page_id', 'page_title', 'query', 'utm', 'date', 'user_id', 'user_email' ), true ) ) {
					$rules['source'] = $source;
					if ( 'query' === $source || 'utm' === $source ) {
						$param = self::text( $raw['parameter'] ?? '', 64 );
						if ( 'utm' === $source ) {
							$rules['parameter'] = in_array( $param, array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' ), true ) ? $param : 'utm_source';
						} elseif ( preg_match( '/^[a-z0-9_-]+$/iD', $param ) && ! preg_match( '/nonce|password|secret|token|passkey|(?:^|_)(?:pwd|key|code|otp|auth|signature|login|pass|session|email)(?:_|$)/i', $param ) ) {
							$rules['parameter'] = $param;
						}
					}
				}
				foreach ( array( 'save', 'email' ) as $key ) {
					if ( isset( $raw[ $key ] ) && in_array( $raw[ $key ], array( 0, '0', false ), true ) ) {
						$rules[ $key ] = 0;
					}
				}
				break;
			case 'text':
			case 'textarea':
				$limit = 'text' === $type ? 500 : 5000;
				$limits = array( 'min_length' => $limit, 'max_length' => $limit );
				$rules['default'] = self::text( $raw['default'] ?? '', $limit, 'textarea' === $type );
				if ( 'text' === $type ) {
					$rules['mask'] = self::text( $raw['mask'] ?? '', 100 );
				}
				break;
			case 'number':
				$rules['prefix'] = self::text( $raw['prefix'] ?? '', 20 );
				$rules['suffix'] = self::text( $raw['suffix'] ?? '', 20 );
				$default = self::text( $raw['default'] ?? '', 50 );
				if ( preg_match( '/^-?\d+(?:\.\d+)?$/D', $default ) ) {
					$rules['default'] = $default;
				}
				break;
			case 'email':
			case 'url':
				foreach ( array( 'domains_allow', 'domains_block' ) as $key ) {
					$rules[ $key ] = self::values( $raw[ $key ] ?? array(), true );
				}
				break;
			case 'phone':
			case 'tel':
			case 'country':
				foreach ( array( 'countries_allow', 'countries_block', 'preferred' ) as $key ) {
					$rules[ $key ] = self::values( $raw[ $key ] ?? array() );
				}
				if ( 'country' !== $type && isset( $raw['format_phone'] ) && empty( $raw['format_phone'] ) ) {
					$rules['format_phone'] = 0;
				}
				break;
			case 'address':
				foreach ( array( 'line1', 'line2', 'city', 'state', 'postal', 'country' ) as $key ) {
					$part = $raw['parts'][ $key ] ?? array();
					$label = self::text( $part['label'] ?? '', 80 );
					if ( '' !== $label ) {
						$rules['parts'][ $key ]['label'] = $label;
					}
					if ( isset( $part['required'] ) && in_array( $part['required'], array( 0, 1, '1', '0' ), true ) ) {
						$rules['parts'][ $key ]['required'] = (int) $part['required'];
					}
				}
				$rules['postal_mask'] = self::text( $raw['postal_mask'] ?? '', 30 );
				break;
			case 'select':
			case 'checkbox':
			case 'multiselect':
			case 'radio':
				if ( $options && in_array( $type, array( 'multiselect', 'checkbox' ), true ) ) {
					$limits = array( 'min_choices' => count( $options ), 'max_choices' => count( $options ) );
					$rules['default'] = array_values( array_intersect( $options, array_filter( (array) ( $raw['default'] ?? array() ), 'is_string' ) ) );
				} elseif ( in_array( $raw['default'] ?? '', $options ?: array( '1' ), true ) ) {
					$rules['default'] = $raw['default'];
				}
				if ( in_array( $type, array( 'select', 'multiselect' ), true ) && in_array( $raw['search'] ?? '', array( 'on', 'off' ), true ) ) {
					$rules['search'] = $raw['search'];
				}
				if ( ! empty( $raw['choices'] ) && is_array( $raw['choices'] ) ) {
					$choices = array();
					foreach ( array_slice( $raw['choices'], 0, 100 ) as $item ) {
						if ( ! is_array( $item ) || ! in_array( $item['value'] ?? null, $options, true ) ) {
							continue;
						}
						$value = $item['value'];
						$label = self::text( $item['label'] ?? '', 80 );
						$description = self::text( $item['description'] ?? '', 240 );
						$image = esc_url_raw( self::text( $item['image'] ?? '', 1024 ), array( 'https', 'http' ) );
						if ( $label !== '' || $description !== '' || $image !== '' ) {
							$choices[ $value ] = array( 'value' => $value, 'label' => '' === $label ? $value : $label, 'description' => $description, 'image' => $image );
						}
					}
					$rules['choices'] = array_values( $choices );
				}
				break;
			case 'datetime':
			case 'date':
				$limits = array( 'min_age' => 150 );
				if ( 'datetime' === $type ) {
					$limits['interval'] = 1440;
					foreach ( array( 'start_time', 'end_time' ) as $key ) {
						if ( is_string( $raw[ $key ] ?? null ) && preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $raw[ $key ] ) ) {
							$rules[ $key ] = $raw[ $key ];
						}
					}
					if ( in_array( $raw['time_format'] ?? '', array( '12', '24' ), true ) ) {
						$rules['time_format'] = $raw['time_format'];
					}
				}
				if ( in_array( $raw['date_format'] ?? '', array( 'd/m/Y', 'm/d/Y', 'Y-m-d' ), true ) ) {
					$rules['date_format'] = $raw['date_format'];
				}
				$rules['weekdays'] = array_values( array_intersect( range( 0, 6 ), array_filter( (array) ( $raw['weekdays'] ?? array() ), 'is_scalar' ) ) );
				foreach ( array( 'min_date', 'max_date' ) as $key ) {
					$date = self::text( $raw[ $key ] ?? '', 10 );
					if ( $date && ! is_wp_error( HMDIA_Registration_Field_Validation::date( $date ) ) ) {
						$rules[ $key ] = $date;
					}
				}
				break;
		}
		foreach ( $limits as $key => $max ) {
			if ( is_numeric( $raw[ $key ] ?? null ) ) {
				$rules[ $key ] = min( $max, max( 1, (int) $raw[ $key ] ) );
			}
		}
		$rules = array_filter( $rules, static function ( $value ) {
			return '' !== $value && array() !== $value;
		} );
		return $rules ? array( 'rules' => $rules ) : array();
	}

	public static function editor( $field, $prefix ) {
		?>
		<div class="hmdia-rule-editor" data-hmdia-rule-editor>
			<input type="hidden" name="<?php echo esc_attr( $prefix . '[rules]' ); ?>" value="<?php echo esc_attr( wp_json_encode( $field['rules'] ?? array() ) ); ?>" data-hmdia-rule-data>
		</div>
		<?php
		HMDIA_Field_Uploads::editor( $field, $prefix );
	}

	public static function marker( $field, $preview = false ) {
		if ( empty( $field['rules'] ) || ( 'address' === $field['type'] && ! array_filter( HMDIA_Registration_Registration_Fields::address_parts( $field ) ) ) ) {
			return;
		}
		$data = $field['rules'] + array(
			'type'     => $field['type'],
			'key'      => $field['key'],
			'label'    => $field['label'],
			'required' => (int) ! empty( $field['required'] ),
			'preview'  => (int) $preview,
			'today'    => wp_date( 'Y-m-d' ),
		);
		echo '<span hidden data-hmdia-rules="' . esc_attr( wp_json_encode( $data ) ) . '"></span>';
	}

	/** Read auxiliary controls only after the parent form has checked its nonce. */
	private static function submitted( $group, $key, $limit ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from the verified submission handler.
		$value = isset( $_POST[ $group ][ $key ] ) && is_string( $_POST[ $group ][ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group ][ $key ] ) ) : '';
		return strlen( $value ) <= $limit ? $value : '';
	}

	/** Client-supplied page context is descriptive only. Never use it for authorization. */
	public static function hidden( $field ) {
		$rules = $field['rules'] ?? array();
		$source = $rules['source'] ?? '';
		switch ( $source ) {
			case '':
				return $field['default_value'] ?? '';
			case 'date':
				return wp_date( 'Y-m-d' );
			case 'user_id':
				return is_user_logged_in() ? (string) get_current_user_id() : '';
			case 'user_email':
				return is_user_logged_in() ? sanitize_email( wp_get_current_user()->user_email ) : '';
		}
		$key = $field['key'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from the verified submission handler.
		$url = isset( $_POST['hmdia_context'][ $key ] ) && is_string( $_POST['hmdia_context'][ $key ] ) ? esc_url_raw( wp_unslash( $_POST['hmdia_context'][ $key ] ), array( 'https', 'http' ) ) : '';
		if ( ! $url || strlen( $url ) > 4096 ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		$site = wp_parse_url( home_url() );
		if ( empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$base = preg_split( '/[?#]/', $url, 2 )[0];
		if ( 'referrer' === $source ) {
			return self::text( $base, 500 );
		}
		foreach ( array( 'host', 'scheme', 'port' ) as $part ) {
			if ( ( $parts[ $part ] ?? '' ) !== ( $site[ $part ] ?? '' ) ) {
				return '';
			}
		}
		if ( 'page_url' === $source ) {
			return self::text( $base, 500 );
		}
		if ( 'query' === $source || 'utm' === $source ) {
			$parameter = $rules['parameter'] ?? '';
			foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
				$pieces = explode( '=', $pair, 2 );
				if ( $parameter && urldecode( $pieces[0] ) === $parameter ) {
					return self::text( urldecode( $pieces[1] ?? '' ), 500 );
				}
			}
			return '';
		}
		$id = url_to_postid( $url );
		if ( ! $id || ! is_post_publicly_viewable( $id ) || post_password_required( $id ) ) {
			return '';
		}
		return 'page_id' === $source ? (string) $id : self::text( get_the_title( $id ), 500 );
	}

	private static function matches( $value, $mask ) {
		if ( '' === $value || '' === $mask ) {
			return true;
		}
		$pattern = strtr( preg_quote( $mask, '~' ), array( '\#' => '[0-9]', 'A' => '[a-zA-Z]', '\*' => '[a-zA-Z0-9]' ) );
		return (bool) preg_match( '~\A' . $pattern . '\z~u', $value );
	}

	private static function denied( $rules, $group, $value ) {
		$allow = $rules[ $group . '_allow' ] ?? array();
		$block = $rules[ $group . '_block' ] ?? array();
		return ( $allow && ! in_array( $value, $allow, true ) ) || in_array( $value, $block, true );
	}

	private static function minutes( $time ) {
		return 60 * (int) substr( $time, 0, 2 ) + (int) substr( $time, 3, 2 );
	}

	private static function valid_date( $rules, $value ) {
		$date = substr( $value, 0, 10 );
		$today = wp_date( 'Y-m-d' );
		if ( ( isset( $rules['min_date'] ) && $date < $rules['min_date'] ) ||
			( isset( $rules['max_date'] ) && $date > $rules['max_date'] ) ||
			( ! empty( $rules['no_past'] ) && $date < $today ) ||
			( ! empty( $rules['no_future'] ) && $date > $today ) ||
			in_array( (int) gmdate( 'w', strtotime( $date . ' UTC' ) ), $rules['weekdays'] ?? array(), true ) ) {
			return false;
		}
		if ( ! empty( $rules['min_age'] ) ) {
			$cutoff = sprintf( '%04d', (int) substr( $today, 0, 4 ) - $rules['min_age'] ) . substr( $today, 4 );
			if ( $date > $cutoff ) {
				return false;
			}
		}
		if ( strlen( $value ) <= 10 ) {
			return true;
		}
		$time = self::minutes( substr( $value, 11 ) );
		$start = self::minutes( $rules['start_time'] ?? '00:00' );
		return $time >= $start && $time <= self::minutes( $rules['end_time'] ?? '23:59' ) && 0 === ( $time - $start ) % ( $rules['interval'] ?? 1 );
	}

	/** Apply only the configured constraints after the native type checks. */
	public static function validate( $field, $value, $country = '', $context = 'registration' ) {
		if ( is_wp_error( $value ) || ( empty( $field['rules'] ) && ! in_array( $field['type'], array( 'text', 'textarea' ), true ) ) ) {
			return $value;
		}
		$r = $field['rules'] ?? array();
		$type = $field['type'];
		$label = $field['label'];
		if ( 'address' === $type ) {
			foreach ( HMDIA_Registration_Registration_Fields::address_parts( $field ) as $part => $visible ) {
				$must = $r['parts'][ $part ]['required'] ?? ( ! empty( $field['required'] ) && in_array( $part, array( 'line1', 'city', 'country' ), true ) );
				if ( $must && $visible && '' === ( $value[ $part ] ?? '' ) ) {
					return new WP_Error( 'hmdia_address_part', sprintf( /* translators: %s: Address field label. */ __( 'Complete the required parts of %s.', 'hmdia-login-registration' ), $label ) );
				}
			}
			if ( ! self::matches( $value['postal'] ?? '', $r['postal_mask'] ?? '' ) ) {
				return new WP_Error( 'hmdia_postal_mask', sprintf( /* translators: %s: Postal code format. */ __( 'Use the postal code format %s.', 'hmdia-login-registration' ), $r['postal_mask'] ) );
			}
			return $value;
		}
		if ( ! empty( $r['confirm'] ) && 0 !== strcasecmp( $value, self::submitted( 'hmdia_confirm', $field['key'], 254 ) ) ) {
			return new WP_Error( 'hmdia_confirmation', __( 'The email addresses do not match.', 'hmdia-login-registration' ) );
		}
		if ( '' === $value || array() === $value ) {
			return $value;
		}
		if ( in_array( $type, array( 'text', 'textarea' ), true ) ) {
			// Count code points like the live counter, with one character per line break.
			$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
			$limit = 'text' === $type ? 500 : ( 'contact' === $context ? 10000 : 5000 );
			$max = min( $limit, $r['max_length'] ?? $limit );
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : preg_match_all( '/./us', $value );
			if ( $length < ( $r['min_length'] ?? 0 ) ) {
				return new WP_Error( 'hmdia_min_length', sprintf( /* translators: %d: Minimum character count. */ __( 'Enter at least %d characters.', 'hmdia-login-registration' ), $r['min_length'] ) );
			}
			if ( false === $length || $length > $max ) {
				return new WP_Error( 'hmdia_max_length', sprintf( /* translators: %d: Maximum character count. */ __( 'Enter no more than %d characters.', 'hmdia-login-registration' ), $max ) );
			}
			if ( ! self::matches( $value, $r['mask'] ?? '' ) ) {
				return new WP_Error( 'hmdia_mask', sprintf( /* translators: %s: Input mask. */ __( 'Use the format %s.', 'hmdia-login-registration' ), $r['mask'] ) );
			}
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) < ( $r['min_choices'] ?? 0 ) ) {
				return new WP_Error( 'hmdia_min_choices', sprintf( /* translators: %d: Minimum choice count. */ __( 'Select at least %d options.', 'hmdia-login-registration' ), $r['min_choices'] ) );
			}
			if ( count( $value ) > ( $r['max_choices'] ?? PHP_INT_MAX ) ) {
				return new WP_Error( 'hmdia_max_choices', sprintf( /* translators: %d: Maximum choice count. */ __( 'Select no more than %d options.', 'hmdia-login-registration' ), $r['max_choices'] ) );
			}
		}
		if ( 'url' === $type || 'email' === $type ) {
			$domain = 'url' === $type ? wp_parse_url( $value, PHP_URL_HOST ) : substr( strrchr( $value, '@' ), 1 );
			if ( ! empty( $r['https'] ) && 0 !== stripos( $value, 'https://' ) ) {
				return new WP_Error( 'hmdia_https', __( 'Enter a URL starting with https://.', 'hmdia-login-registration' ) );
			}
			if ( self::denied( $r, 'domains', strtolower( rtrim( $domain, '.' ) ) ) ) {
				return new WP_Error( 'hmdia_domain', __( 'Enter an allowed domain.', 'hmdia-login-registration' ) );
			}
		}
		if ( 'country' === $type || 'phone' === $type || 'tel' === $type ) {
			$iso = 'country' === $type ? $value : strtoupper( (string) $country );
			if ( self::denied( $r, 'countries', $iso ) || ( ! empty( $r['countries_block'] ) && ! $iso ) ) {
				return new WP_Error( 'hmdia_country', __( 'Select an allowed country.', 'hmdia-login-registration' ) );
			}
		}
		if ( in_array( $type, array( 'date', 'datetime' ), true ) && ! self::valid_date( $r, $value ) ) {
			return new WP_Error( 'hmdia_date_bounds', __( 'Choose an allowed date and time.', 'hmdia-login-registration' ) );
		}
		return $value;
	}

	public static function labels() {
		return array(
			'confirm' => /* translators: %s: Field setting or label. */ __( 'Confirm %s', 'hmdia-login-registration' ),
			'mismatch' => __( 'The email addresses do not match.', 'hmdia-login-registration' ),
			'domain' => __( 'Enter an allowed domain.', 'hmdia-login-registration' ),
			'secure' => __( 'Enter a URL starting with https://.', 'hmdia-login-registration' ),
			'mask' => /* translators: %s: Field setting or label. */ __( 'Use the format %s.', 'hmdia-login-registration' ),
			'min' => /* translators: %d: Field setting or label. */ __( 'Enter at least %d characters.', 'hmdia-login-registration' ),
			'max' => /* translators: %d: Field setting or label. */ __( 'Enter no more than %d characters.', 'hmdia-login-registration' ),
			'minChoices' => /* translators: %d: Field setting or label. */ __( 'Select at least %d options.', 'hmdia-login-registration' ),
			'maxChoices' => /* translators: %d: Field setting or label. */ __( 'Select no more than %d options.', 'hmdia-login-registration' ),
			'date' => __( 'Choose an allowed date.', 'hmdia-login-registration' ),
			'time' => __( 'Choose a time.', 'hmdia-login-registration' ),
			'search' => __( 'Search options', 'hmdia-login-registration' ),
			'all' => __( 'Select all', 'hmdia-login-registration' ),
			'clear' => __( 'Clear selection', 'hmdia-login-registration' ),
		);
	}

	public static function assets( $admin = false ) {
		$files = array( 'field-rules', 'field-uploads' );
		if ( $admin ) {
			$files[] = 'field-rules-admin';
		}
		foreach ( $files as $file ) {
			$handle = 'hmdia-registration-' . $file;
			$script = 'assets/js/' . $file . '.js';
			$style = 'assets/css/' . $file . '.css';
			if ( is_file( HMDIA_REGISTRATION_DIR . $script ) ) {
				$ver = HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $script ), 0, 12 );
				wp_enqueue_script( $handle, HMDIA_REGISTRATION_URL . $script, array( 'hmdia-registration-browser-compat' ), $ver, true );
			}
			if ( is_file( HMDIA_REGISTRATION_DIR . $style ) ) {
				$ver = HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $style ), 0, 12 );
				wp_enqueue_style( $handle, HMDIA_REGISTRATION_URL . $style, array(), $ver );
			}
		}
		wp_localize_script( 'hmdia-registration-field-rules', 'HMDIA_Field_Rules_Text', self::labels() );
		if ( $admin ) {
			global $wp_locale;
			$weekdays = array();
			foreach ( range( 0, 6 ) as $day ) {
				$weekdays[] = $wp_locale->get_weekday( $day );
			}
			wp_localize_script( 'hmdia-registration-field-rules-admin', 'HMDIA_Field_Editor_Text', array(
				'partLabels' => HMDIA_Registration_Registration_Fields::address_part_labels(),
				'dayNames'   => $weekdays,
				'today'      => wp_date( 'Y-m-d' ),
				'countries'  => array_keys( HMDIA_Registration_Registration_Fields::countries() ),
				'default' => __( 'Default value', 'hmdia-login-registration' ),
				'min_length' => __( 'Minimum characters', 'hmdia-login-registration' ),
				'max_length' => __( 'Maximum characters', 'hmdia-login-registration' ),
				'counter' => __( 'Show character count', 'hmdia-login-registration' ),
				'auto_height' => __( 'Expand as the user types', 'hmdia-login-registration' ),
				'mask' => __( 'Input mask', 'hmdia-login-registration' ),
				'hint' => __( '# = digit, A = letter, * = letter or digit', 'hmdia-login-registration' ),
				'confirm' => __( 'Confirm email address', 'hmdia-login-registration' ),
				'domains_allow' => __( 'Allowed domains', 'hmdia-login-registration' ),
				'domains_block' => __( 'Blocked domains', 'hmdia-login-registration' ),
				'domainsHint' => __( 'Separate exact domains with commas. Leave blank for no restriction.', 'hmdia-login-registration' ),
				'https' => __( 'Require HTTPS', 'hmdia-login-registration' ),
				'countries_allow' => __( 'Allowed countries', 'hmdia-login-registration' ),
				'countries_block' => __( 'Blocked countries', 'hmdia-login-registration' ),
				'preferredHelp' => array(
					__( 'These countries appear at the top of the country dropdown for easier selection.', 'hmdia-login-registration' ),
				),
				'preferred' => __( 'Preferred countries', 'hmdia-login-registration' ),
				'countryHint' => __( 'Enter two-letter country codes separated by commas, e.g. US, CA, GB.', 'hmdia-login-registration' ),
				'format_phone' => __( 'Format phone number automatically', 'hmdia-login-registration' ),
				'hide_flags' => __( 'Hide flags', 'hmdia-login-registration' ),
				'prefix' => __( 'Prefix', 'hmdia-login-registration' ),
				'suffix' => __( 'Suffix', 'hmdia-login-registration' ),
				'search' => __( 'Search options', 'hmdia-login-registration' ),
				'select_all' => __( 'Show Select all', 'hmdia-login-registration' ),
				'min_choices' => __( 'Minimum selections', 'hmdia-login-registration' ),
				'max_choices' => __( 'Maximum selections', 'hmdia-login-registration' ),
				'choices' => __( 'Option labels and details', 'hmdia-login-registration' ),
				'label' => __( 'Display label', 'hmdia-login-registration' ),
				'description' => __( 'Description', 'hmdia-login-registration' ),
				'image' => __( 'Image URL', 'hmdia-login-registration' ),
				'min_date' => __( 'Earliest date', 'hmdia-login-registration' ),
				'max_date' => __( 'Latest date', 'hmdia-login-registration' ),
				'no_past' => __( 'Disable past dates', 'hmdia-login-registration' ),
				'no_future' => __( 'Disable future dates', 'hmdia-login-registration' ),
				'min_age' => __( 'Minimum age (years)', 'hmdia-login-registration' ),
				'date_format' => __( 'Date format', 'hmdia-login-registration' ),
				'time_format' => __( 'Time format', 'hmdia-login-registration' ),
				'interval' => __( 'Time interval (minutes)', 'hmdia-login-registration' ),
				'start_time' => __( 'Earliest time', 'hmdia-login-registration' ),
				'end_time' => __( 'Latest time', 'hmdia-login-registration' ),
				'weekdays' => __( 'Disabled weekdays', 'hmdia-login-registration' ),
				'parts' => __( 'Address labels and requirements', 'hmdia-login-registration' ),
				'postalHelp' => array(
					__( 'Use # for a digit, A for a letter, and * for a letter or digit.', 'hmdia-login-registration' ),
					__( 'Canada: A#A #A# (M5V 3L9)', 'hmdia-login-registration' ),
					__( 'USA: ##### (90210)', 'hmdia-login-registration' ),
					__( 'Leave blank to allow any format.', 'hmdia-login-registration' ),
				),
				'moreInfo' => /* translators: %s: Field setting name. */ __( 'More information about %s', 'hmdia-login-registration' ),
				'postal_mask' => __( 'Postal code mask', 'hmdia-login-registration' ),
				'source' => __( 'Value source', 'hmdia-login-registration' ),
				'fixed' => __( 'Custom value', 'hmdia-login-registration' ),
				'referrer' => __( 'Referring page', 'hmdia-login-registration' ),
				'page_url' => __( 'Page URL', 'hmdia-login-registration' ),
				'page_id' => __( 'Page ID', 'hmdia-login-registration' ),
				'page_title' => __( 'Page title', 'hmdia-login-registration' ),
				'query' => __( 'URL parameter', 'hmdia-login-registration' ),
				'utm' => __( 'UTM parameter', 'hmdia-login-registration' ),
				'date' => __( 'Current date', 'hmdia-login-registration' ),
				'user_id' => __( 'Current user ID', 'hmdia-login-registration' ),
				'user_email' => __( 'Current user email', 'hmdia-login-registration' ),
				'parameter' => __( 'Parameter name', 'hmdia-login-registration' ),
				'save' => __( 'Save in submissions', 'hmdia-login-registration' ),
				'saveUser' => __( 'Save with the user profile', 'hmdia-login-registration' ),
				'email' => __( 'Include in emails', 'hmdia-login-registration' ),
				'auto' => __( 'Automatic', 'hmdia-login-registration' ),
				'on' => __( 'On', 'hmdia-login-registration' ),
				'off' => __( 'Off', 'hmdia-login-registration' ),
				'required' => __( 'Required', 'hmdia-login-registration' ),
				'optional' => __( 'Optional', 'hmdia-login-registration' ),
				'inherit' => __( 'Use field setting', 'hmdia-login-registration' ),
				'none' => __( 'None', 'hmdia-login-registration' ),
				'checked' => __( 'Checked by default', 'hmdia-login-registration' ),
				'hours12' => __( '12-hour', 'hmdia-login-registration' ),
				'hours24' => __( '24-hour', 'hmdia-login-registration' ),
				'invalidRange' => __( 'The maximum must be at least the minimum.', 'hmdia-login-registration' ),
				'invalidKey' => __( 'Use a non-sensitive parameter with letters, digits, dashes or underscores.', 'hmdia-login-registration' ),
				'min_rows' => __( 'Minimum rows', 'hmdia-login-registration' ),
				'max_rows' => __( 'Maximum rows', 'hmdia-login-registration' ),
				'default_cells' => __( 'Default cell values', 'hmdia-login-registration' ),
				'invalidDefault' => __( 'Choose a default within the limits.', 'hmdia-login-registration' ),
				'disallowed' => __( 'Allowed and blocked lists overlap.', 'hmdia-login-registration' ),
				'invalidCountry' => __( 'Enter a valid two-letter country code.', 'hmdia-login-registration' ),
				'invalidDomain' => __( 'Enter a valid domain name.', 'hmdia-login-registration' ),
			) );
		}
	}

	public static function preview_css() {
		$css = '';
		foreach ( array( 'field-rules', 'field-uploads' ) as $file ) {
			$path = HMDIA_REGISTRATION_DIR . 'assets/css/' . $file . '.css';
			if ( is_file( $path ) ) {
				$css .= file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local preview assets.
			}
		}
		return $css;
	}
}
