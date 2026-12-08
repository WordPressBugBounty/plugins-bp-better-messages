<?php

$bm_rooms_list_atts = array(
	'ids'      => implode( ',', array_map( 'intval', isset( $attributes['ids'] ) ? (array) $attributes['ids'] : array() ) ),
	'orderby'  => isset( $attributes['orderby'] ) ? (string) $attributes['orderby'] : '',
	'order'    => isset( $attributes['order'] ) ? (string) $attributes['order'] : '',
	'per_page' => isset( $attributes['perPage'] ) ? (int) $attributes['perPage'] : 20,
	'search'   => ! empty( $attributes['search'] ) ? '1' : '0',
	'layout'   => isset( $attributes['layout'] ) ? (string) $attributes['layout'] : 'list',
	'columns'  => isset( $attributes['columns'] ) ? (int) $attributes['columns'] : 3,
	'show'     => implode( ',', isset( $attributes['show'] ) ? array_map( 'strval', (array) $attributes['show'] ) : array() ),
	'open'     => isset( $attributes['open'] ) ? (string) $attributes['open'] : 'auto',
);
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes() ); ?>>
	<?php echo Better_Messages()->chats->rooms_list( $bm_rooms_list_atts ); ?>
</div>
