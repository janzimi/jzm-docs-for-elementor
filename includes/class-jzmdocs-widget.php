<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Utils;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Icons_Manager;

class JZM_Docs_List_Widget extends Widget_Base {

    private $global_settings;

    public function __construct( $data = array(), $args = null ) {
        parent::__construct( $data, $args );
        $this->global_settings = JZM_Docs_Plugin::get_settings();
    }

    public function get_name() {
        return 'jzmdocs_list';
    }

    public function get_title() {
        return __( 'Document List', 'jzm-docs-for-elementor' );
    }

    public function get_icon() {
        return 'eicon-bullet-list';
    }

    public function get_categories() {
        return array( 'basic' );
    }

    public function get_script_depends() {
        return array( 'jzmdocs-tooltip' );
    }

    public function get_style_depends() {
        return array( 'jzmdocs-styles' );
    }

    protected function register_controls() {

        $default_icon_type = 'icon';
        $icon_cert_val     = ! empty( $this->global_settings['icon_cert'] ) ? $this->global_settings['icon_cert'] : 'jzm-icon jzm-icon-cert-st-rib';
        $icon_pdf_val      = ! empty( $this->global_settings['icon_pdf'] ) ? $this->global_settings['icon_pdf'] : 'jzm-icon jzm-icon-pdf-st-rib';
        $default_icon_lib  = 'janzimi-icons';
        $default_doc_label = __( 'Document', 'jzm-docs-for-elementor' );
        $title_pattern     = (string) ( $this->global_settings['title_pattern'] ?? $default_doc_label );

        $this->start_controls_section(
            'section_content',
            array(
                'label' => __( 'Content', 'jzm-docs-for-elementor' ),
                'tab'   => Controls_Manager::TAB_CONTENT,
            )
        );

        $repeater = new Repeater();

        $repeater->add_control(
            'title',
            array(
                'label'       => __( 'Icon Hover Tooltip', 'jzm-docs-for-elementor' ),
                'type'        => Controls_Manager::TEXT,
                'default'     => str_replace( '{number}', '1', $title_pattern ),
                'label_block' => true,
                'description' => __( 'Automatically populated with digital signature details when a signed PDF is selected.', 'jzm-docs-for-elementor' ),
            )
        );

        $repeater->add_control(
            'text',
            array(
                'label'       => __( 'Text', 'jzm-docs-for-elementor' ),
                'type'        => Controls_Manager::TEXT,
                'default'     => __( 'List Item', 'jzm-docs-for-elementor' ),
                'label_block' => true,
            )
        );

        $repeater->add_control(
            'link',
            array(
                'label'       => __( 'Link', 'jzm-docs-for-elementor' ),
                'type'        => Controls_Manager::URL,
                'placeholder' => 'https://...',
                'label_block' => true,
                'default'     => array(
                    'url'         => '',
                    'is_external' => true,
                    'nofollow'    => false,
                ),
            )
        );

        $reparse_label = esc_attr__( 'Re-read digital signature from the linked file', 'jzm-docs-for-elementor' );
        $repeater->add_control(
            'file_picker_btn',
            array(
                'type'            => Controls_Manager::RAW_HTML,
                'raw'             => '
                    <div class="jzmdocs-elementor-fm-actions">
                        <button type="button" class="elementor-button jzmdocs-editor-btn jzmdocs-editor-btn-primary jzmdocs-open-fm-btn">
                            <span class="dashicons dashicons-open-folder" aria-hidden="true"></span>
                            <span>' . esc_html__( 'Select / Upload File', 'jzm-docs-for-elementor' ) . '</span>
                        </button>
                        <button type="button" class="elementor-button jzmdocs-editor-btn jzmdocs-editor-btn-secondary jzmdocs-reparse-sig-btn" title="' . $reparse_label . '" aria-label="' . $reparse_label . '">
                            <span class="dashicons dashicons-update" aria-hidden="true"></span>
                            <span>' . esc_html__( 'Sig', 'jzm-docs-for-elementor' ) . '</span>
                        </button>
                    </div>
                    <div class="jzmdocs-fm-pick-status" role="status" aria-live="polite"></div>
                ',
                'content_classes' => 'jzmdocs-fm-control-wrapper',
            )
        );

        $repeater->add_control(
            'icon_type',
            array(
                'label'   => __( 'Type', 'jzm-docs-for-elementor' ),
                'type'    => Controls_Manager::SELECT,
                'options' => array(
                    'icon'  => __( 'Icon', 'jzm-docs-for-elementor' ),
                    'image' => __( 'Image', 'jzm-docs-for-elementor' ),
                ),
                'default' => $default_icon_type,
            )
        );

        $repeater->add_control(
            'image',
            array(
                'label'     => __( 'Image', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::MEDIA,
                'default'   => array(
                    'url' => Utils::get_placeholder_image_src(),
                ),
                'condition' => array( 'icon_type' => 'image' ),
            )
        );

        $repeater->add_control(
            'selected_icon',
            array(
                'label'     => __( 'Icon', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::ICONS,
                'default'   => array(
                    'value'   => $icon_cert_val,
                    'library' => $default_icon_lib,
                ),
                'condition' => array( 'icon_type' => 'icon' ),
            )
        );

        $this->add_control(
            'items',
            array(
                'label'       => __( 'List Items', 'jzm-docs-for-elementor' ),
                'type'        => Controls_Manager::REPEATER,
                'fields'      => $repeater->get_controls(),
                'default'     => array(
                    array(
                        'text'          => __( 'First Item (Signed)', 'jzm-docs-for-elementor' ),
                        'title'         => str_replace( '{number}', '1', $title_pattern ),
                        'icon_type'     => 'icon',
                        'selected_icon' => array(
                            'value'   => $icon_cert_val,
                            'library' => $default_icon_lib,
                        ),
                        'link'          => array(
                            'url'         => '',
                            'is_external' => true,
                            'nofollow'    => false,
                        ),
                    ),
                    array(
                        'text'          => __( 'Second Item (PDF)', 'jzm-docs-for-elementor' ),
                        'title'         => str_replace( '{number}', '2', $title_pattern ),
                        'icon_type'     => 'icon',
                        'selected_icon' => array(
                            'value'   => $icon_pdf_val,
                            'library' => $default_icon_lib,
                        ),
                        'link'          => array(
                            'url'         => '',
                            'is_external' => true,
                            'nofollow'    => false,
                        ),
                    ),
                ),
                'title_field' => '{{{ text }}}',
            )
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_text_style',
            array(
                'label' => __( 'Text', 'jzm-docs-for-elementor' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            )
        );

        $this->add_control(
            'text_color',
            array(
                'label'     => __( 'Color', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::COLOR,
                'default'   => $this->global_settings['text_color'],
                'selectors' => array( '{{WRAPPER}} .jzmdocs-text' => 'color: {{VALUE}};' ),
            )
        );

        $this->add_control(
            'text_color_hover',
            array(
                'label'     => __( 'Hover Color', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::COLOR,
                'default'   => $this->global_settings['text_color_hover'],
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:hover .jzmdocs-text' => 'color: {{VALUE}};' ),
            )
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            array(
                'name'     => 'text_typography',
                'selector' => '{{WRAPPER}} .jzmdocs-text',
            )
        );

        $this->add_responsive_control(
            'text_padding',
            array(
                'label'      => __( 'Text Padding', 'jzm-docs-for-elementor' ),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => array( 'px', 'em', '%' ),
                'selectors'  => array(
                    '{{WRAPPER}} .jzmdocs-text' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ),
            )
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_image_style',
            array(
                'label' => __( 'Images', 'jzm-docs-for-elementor' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            )
        );

        $this->add_control(
            'image_position',
            array(
                'label'   => __( 'Position', 'jzm-docs-for-elementor' ),
                'type'    => Controls_Manager::SELECT,
                'options' => array(
                    'left'   => __( 'Left', 'jzm-docs-for-elementor' ),
                    'center' => __( 'Top (Center)', 'jzm-docs-for-elementor' ),
                    'right'  => __( 'Right', 'jzm-docs-for-elementor' ),
                ),
                'default' => $this->global_settings['image_position'] ?? 'left',
            )
        );

        $this->add_responsive_control(
            'image_width',
            array(
                'label'      => __( 'Width', 'jzm-docs-for-elementor' ),
                'type'       => Controls_Manager::SLIDER,
                'size_units' => array( 'px', '%' ),
                'range'      => array( 'px' => array( 'min' => 10, 'max' => 300 ) ),
                'default'    => array(
                    'size' => $this->global_settings['image_width'],
                    'unit' => $this->global_settings['image_width_unit'],
                ),
                'selectors'  => array( '{{WRAPPER}} .jzmdocs-image img' => 'width: {{SIZE}}{{UNIT}};' ),
            )
        );

        $this->add_responsive_control(
            'image_height',
            array(
                'label'       => __( 'Height', 'jzm-docs-for-elementor' ),
                'type'        => Controls_Manager::SLIDER,
                'size_units'  => array( 'px', '%' ),
                'range'       => array( 'px' => array( 'min' => 10, 'max' => 300 ) ),
                'default'     => array(
                    'size' => $this->global_settings['image_height'] ?? '',
                    'unit' => ! empty( $this->global_settings['image_height_unit'] ) ? $this->global_settings['image_height_unit'] : 'px',
                ),
                'selectors'   => array( '{{WRAPPER}} .jzmdocs-image img' => 'height: {{SIZE}}{{UNIT}};' ),
                'render_type' => 'template',
            )
        );

        $this->add_control(
            'image_fit',
            array(
                'label'     => __( 'Object Fit', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::SELECT,
                'options'   => array(
                    'cover'      => __( 'Cover', 'jzm-docs-for-elementor' ),
                    'contain'    => __( 'Contain', 'jzm-docs-for-elementor' ),
                    'fill'       => __( 'Fill', 'jzm-docs-for-elementor' ),
                    'scale-down' => __( 'Scale Down', 'jzm-docs-for-elementor' ),
                ),
                'default'   => $this->global_settings['image_fit'],
                'selectors' => array( '{{WRAPPER}} .jzmdocs-image img' => 'object-fit: {{VALUE}};' ),
            )
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            array(
                'name'     => 'image_border',
                'selector' => '{{WRAPPER}} .jzmdocs-image img',
            )
        );

        $this->add_control(
            'image_border_radius',
            array(
                'label'      => __( 'Border Radius', 'jzm-docs-for-elementor' ),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => array( 'px', '%', 'em' ),
                'selectors'  => array(
                    '{{WRAPPER}} .jzmdocs-image img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ),
            )
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_icon_style',
            array(
                'label' => __( 'Icons', 'jzm-docs-for-elementor' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            )
        );

        $this->add_responsive_control(
            'icon_size',
            array(
                'label'      => __( 'Size', 'jzm-docs-for-elementor' ),
                'type'       => Controls_Manager::SLIDER,
                'size_units' => array( 'px', 'em', 'rem' ),
                'range'      => array(
                    'px' => array( 'min' => 10, 'max' => 200 ),
                ),
                'default'    => array(
                    'size' => $this->global_settings['icon_size'],
                    'unit' => 'px',
                ),
                'selectors'  => array(
                    '{{WRAPPER}} .jzmdocs-icon'     => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .jzmdocs-icon i'   => 'font-size: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .jzmdocs-icon svg' => 'width: 100%; height: 100%;',
                ),
            )
        );

        $this->add_control(
            'use_type_colors',
            array(
                'label'        => __( 'Colors by File Type', 'jzm-docs-for-elementor' ),
                'description'  => __( 'Use individual colors for Signed PDF, PDF, DOC, XLS, PPT, and ZIP from the global plugin settings.', 'jzm-docs-for-elementor' ),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => __( 'Yes', 'jzm-docs-for-elementor' ),
                'label_off'    => __( 'No', 'jzm-docs-for-elementor' ),
                'return_value' => 'yes',
                'default'      => $this->global_settings['use_type_colors'] ?? 'yes',
            )
        );

        $this->add_control(
            'icon_color',
            array(
                'label'     => __( 'Uniform Icon Color', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::COLOR,
                'default'   => $this->global_settings['icon_color'],
                'condition' => array( 'use_type_colors!' => 'yes' ),
                'selectors' => array(
                    '{{WRAPPER}} .jzmdocs-icon i'   => 'color: {{VALUE}};',
                    '{{WRAPPER}} .jzmdocs-icon svg' => 'fill: {{VALUE}};',
                ),
            )
        );

        $this->add_responsive_control(
            'icon_gap',
            array(
                'label'      => __( 'Gap to Text', 'jzm-docs-for-elementor' ),
                'type'       => Controls_Manager::SLIDER,
                'size_units' => array( 'px', 'em' ),
                'default'    => array(
                    'size' => intval( $this->global_settings['icon_gap'] ?? 15 ),
                    'unit' => 'px',
                ),
                'selectors'  => array(
                    '{{WRAPPER}} .jzmdocs-item' => 'gap: {{SIZE}}{{UNIT}};',
                ),
            )
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_list_and_separator',
            array(
                'label' => __( 'List & Separator', 'jzm-docs-for-elementor' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            )
        );

        $this->add_control(
            'list_alignment',
            array(
                'label'   => __( 'Item Alignment', 'jzm-docs-for-elementor' ),
                'type'    => Controls_Manager::CHOOSE,
                'options' => array(
                    'left'   => array(
                        'title' => __( 'Left', 'jzm-docs-for-elementor' ),
                        'icon'  => 'eicon-text-align-left',
                    ),
                    'center' => array(
                        'title' => __( 'Center', 'jzm-docs-for-elementor' ),
                        'icon'  => 'eicon-text-align-center',
                    ),
                    'right'  => array(
                        'title' => __( 'Right', 'jzm-docs-for-elementor' ),
                        'icon'  => 'eicon-text-align-right',
                    ),
                ),
                'default' => $this->global_settings['list_alignment'] ?? 'left',
                'toggle'  => false,
            )
        );

        $this->add_responsive_control(
            'items_spacing',
            array(
                'label'     => __( 'Items Spacing', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::SLIDER,
                'default'   => array(
                    'size' => $this->global_settings['items_spacing'],
                    'unit' => $this->global_settings['items_spacing_unit'],
                ),
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:not(:last-child)' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
            )
        );

        $this->add_control(
            'separator_enable',
            array(
                'label'        => __( 'Enable Separator', 'jzm-docs-for-elementor' ),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => __( 'Yes', 'jzm-docs-for-elementor' ),
                'label_off'    => __( 'No', 'jzm-docs-for-elementor' ),
                'return_value' => 'yes',
                'default'      => $this->global_settings['separator_enable'],
            )
        );

        $this->add_control(
            'separator_style',
            array(
                'label'     => __( 'Style', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::SELECT,
                'options'   => array(
                    'solid'  => __( 'Solid', 'jzm-docs-for-elementor' ),
                    'double' => __( 'Double', 'jzm-docs-for-elementor' ),
                    'dotted' => __( 'Dotted', 'jzm-docs-for-elementor' ),
                    'dashed' => __( 'Dashed', 'jzm-docs-for-elementor' ),
                ),
                'default'   => $this->global_settings['separator_style'],
                'condition' => array( 'separator_enable' => 'yes' ),
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:not(:last-child)' => 'border-bottom-style: {{VALUE}};' ),
            )
        );

        $this->add_control(
            'separator_width',
            array(
                'label'     => __( 'Width', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::SLIDER,
                'default'   => array( 'size' => $this->global_settings['separator_width'], 'unit' => 'px' ),
                'condition' => array( 'separator_enable' => 'yes' ),
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:not(:last-child)' => 'border-bottom-width: {{SIZE}}{{UNIT}};' ),
            )
        );

        $this->add_control(
            'separator_color',
            array(
                'label'     => __( 'Color', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::COLOR,
                'default'   => $this->global_settings['separator_color'],
                'condition' => array( 'separator_enable' => 'yes' ),
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:not(:last-child)' => 'border-bottom-color: {{VALUE}};' ),
            )
        );

        $this->add_responsive_control(
            'separator_spacing',
            array(
                'label'     => __( 'Spacing', 'jzm-docs-for-elementor' ),
                'type'      => Controls_Manager::SLIDER,
                'default'   => array( 'size' => $this->global_settings['separator_spacing'], 'unit' => 'px' ),
                'condition' => array( 'separator_enable' => 'yes' ),
                'selectors' => array( '{{WRAPPER}} .jzmdocs-item:not(:last-child)' => 'padding-bottom: {{SIZE}}{{UNIT}};' ),
            )
        );

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();

        if ( empty( $settings['items'] ) ) {
            echo '<div class="elementor-alert elementor-alert-info">' . esc_html__( 'Add items to the list', 'jzm-docs-for-elementor' ) . '</div>';
            return;
        }

        $default_doc_label = __( 'Document', 'jzm-docs-for-elementor' );
        $default_stubs     = array( '', 'Document', $default_doc_label );
        $title_pattern     = (string) ( $this->global_settings['title_pattern'] ?? $default_doc_label );
        $align             = ! empty( $settings['list_alignment'] ) ? (string) $settings['list_alignment'] : (string) ( $this->global_settings['list_alignment'] ?? 'left' );
        $img_pos           = ! empty( $settings['image_position'] ) ? (string) $settings['image_position'] : (string) ( $this->global_settings['image_position'] ?? 'left' );
        $use_type_colors   = isset( $settings['use_type_colors'] ) ? ( 'yes' === $settings['use_type_colors'] ) : ( ( $this->global_settings['use_type_colors'] ?? 'yes' ) === 'yes' );
        $icon_tabs         = class_exists( '\Elementor\Icons_Manager' ) ? Icons_Manager::get_icon_manager_tabs() : array();

        $list_classes = array(
            'jzmdocs-list',
            'jzmdocs-align-' . sanitize_html_class( $align ),
            'jzmdocs-img-pos-' . sanitize_html_class( $img_pos ),
        );

        if ( $use_type_colors ) {
            $list_classes[] = 'jzmdocs-type-colors';
        }

        if ( isset( $settings['separator_enable'] ) && 'yes' === $settings['separator_enable'] ) {
            $list_classes[] = 'jzmdocs-list-with-separator';
        }
        ?>
        <ul class="<?php echo esc_attr( implode( ' ', $list_classes ) ); ?>">
            <?php
            foreach ( $settings['items'] as $index => $item ) :
                $raw_title   = isset( $item['title'] ) ? trim( (string) $item['title'] ) : '';
                $is_def_stub = in_array( $raw_title, $default_stubs, true );
                $title       = ! $is_def_stub
                    ? $raw_title
                    : str_replace( '{number}', (string) ( $index + 1 ), $title_pattern );
                $text        = ! empty( $item['text'] ) ? (string) $item['text'] : '';
                $has_link    = ! empty( $item['link']['url'] );
                $is_external = ! empty( $item['link']['is_external'] );
                $rel_parts   = array();
                if ( $is_external ) {
                    $rel_parts[] = 'noopener';
                }
                if ( ! empty( $item['link']['nofollow'] ) ) {
                    $rel_parts[] = 'nofollow';
                }
                $icon_type = $item['icon_type'] ?? 'icon';
                ?>
                <li class="jzmdocs-item">
                    <?php if ( 'icon' === $icon_type && ! empty( $item['selected_icon']['value'] ) ) : ?>
                        <div class="jzmdocs-icon"<?php if ( '' !== $title ) : ?> data-jzmdocs-tooltip="<?php echo esc_attr( $title ); ?>"<?php endif; ?>>
                            <?php
                            $icon_lib = (string) ( $item['selected_icon']['library'] ?? 'janzimi-icons' );
                            JZM_Docs_Plugin::enqueue_icon_fonts( $icon_lib );

                            if ( 'janzimi-icons' === $icon_lib && is_string( $item['selected_icon']['value'] ) ) {
                                echo '<i class="' . esc_attr( $item['selected_icon']['value'] ) . '" aria-hidden="true"></i>';
                            } elseif ( 'svg' === $icon_lib || isset( $icon_tabs[ $icon_lib ] ) ) {
                                Icons_Manager::render_icon( $item['selected_icon'], array( 'aria-hidden' => 'true' ) );
                            } elseif ( is_string( $item['selected_icon']['value'] ) ) {
                                echo '<i class="' . esc_attr( $item['selected_icon']['value'] ) . '" aria-hidden="true"></i>';
                            }
                            ?>
                        </div>
                    <?php elseif ( ! empty( $item['image']['url'] ) ) : ?>
                        <div class="jzmdocs-image">
                            <img src="<?php echo esc_url( $item['image']['url'] ); ?>" alt="<?php echo esc_attr( $text ); ?>"<?php if ( '' !== $title ) : ?> data-jzmdocs-tooltip="<?php echo esc_attr( $title ); ?>"<?php endif; ?>>
                        </div>
                    <?php endif; ?>

                    <div class="jzmdocs-content">
                        <?php if ( $has_link ) : ?>
                            <a href="<?php echo esc_url( $item['link']['url'] ); ?>"<?php if ( $is_external ) : ?> target="_blank"<?php endif; ?><?php if ( ! empty( $rel_parts ) ) : ?> rel="<?php echo esc_attr( implode( ' ', $rel_parts ) ); ?>"<?php endif; ?>>
                                <span class="jzmdocs-text"><?php echo esc_html( $text ); ?></span>
                            </a>
                        <?php else : ?>
                            <span class="jzmdocs-text"><?php echo esc_html( $text ); ?></span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }

    protected function content_template() {
        $default_doc_label = __( 'Document', 'jzm-docs-for-elementor' );
        $preview_defaults  = array(
            'title_pattern'   => $this->global_settings['title_pattern'] ?? $default_doc_label,
            'default_stubs'   => array_values( array_unique( array( '', 'Document', $default_doc_label ) ) ),
            'list_alignment'  => $this->global_settings['list_alignment'] ?? 'left',
            'image_position'  => $this->global_settings['image_position'] ?? 'left',
            'use_type_colors' => $this->global_settings['use_type_colors'] ?? 'yes',
        );
        ?>
        <#
        if ( ! settings.items || settings.items.length === 0 ) {
            #>
            <div class="elementor-alert elementor-alert-info"><?php echo esc_html__( 'Add items to the list', 'jzm-docs-for-elementor' ); ?></div>
            <#
            return;
        }

        var globalSettings = <?php echo wp_json_encode( $preview_defaults ); ?>;

        function getDefaultTitle( index ) {
            var pattern = ( typeof globalSettings.title_pattern !== 'undefined' ) ? globalSettings.title_pattern : 'Document';
            return String( pattern ).replace( '{number}', index + 1 );
        }

        var align = settings.list_alignment || globalSettings.list_alignment || 'left';
        var imgPos = settings.image_position || globalSettings.image_position || 'left';
        var useTypeColors = ( typeof settings.use_type_colors !== 'undefined' ) ? ( settings.use_type_colors === 'yes' ) : ( globalSettings.use_type_colors !== 'no' );
        var listClass = 'jzmdocs-list jzmdocs-align-' + align + ' jzmdocs-img-pos-' + imgPos;

        if ( useTypeColors ) {
            listClass += ' jzmdocs-type-colors';
        }
        if ( settings.separator_enable === 'yes' ) {
            listClass += ' jzmdocs-list-with-separator';
        }
        #>
        <ul class="{{ listClass }}">
            <#
            _.each( settings.items, function( item, index ) {
                var rawTitle = item.title ? String( item.title ).trim() : '';
                var isDefStub = ( globalSettings.default_stubs.indexOf( rawTitle ) !== -1 );
                var title = !isDefStub ? rawTitle : getDefaultTitle( index );
                var text = item.text || '';
                var hasLink = !!( item.link && item.link.url );
                var linkTarget = ( item.link && item.link.is_external ) ? ' target="_blank"' : '';
                var relParts = [];
                if ( item.link && item.link.is_external ) relParts.push( 'noopener' );
                if ( item.link && item.link.nofollow ) relParts.push( 'nofollow' );
                var linkRel = relParts.length ? ' rel="' + relParts.join( ' ' ) + '"' : '';
            #>
                <li class="jzmdocs-item">
                    <# if ( item.icon_type === 'icon' && item.selected_icon && item.selected_icon.value ) { #>
                        <div class="jzmdocs-icon" data-jzmdocs-tooltip="{{ _.escape( title ) }}">
                            <#
                            if ( item.selected_icon.library === 'janzimi-icons' && typeof item.selected_icon.value === 'string' ) { #>
                                <i class="{{ _.escape( item.selected_icon.value ) }}" aria-hidden="true"></i>
                            <# } else {
                                var iconHTML = elementor.helpers.renderIcon( view, item.selected_icon, { 'aria-hidden': true }, 'i' , 'object' );
                                if ( iconHTML && iconHTML.rendered ) { #>
                                    {{{ iconHTML.value }}}
                                <# } else { #>
                                    <i class="{{ _.escape( item.selected_icon.value ) }}" aria-hidden="true"></i>
                                <# }
                            } #>
                        </div>
                    <# } else if ( item.image && item.image.url ) { #>
                        <div class="jzmdocs-image">
                            <img src="{{ _.escape( item.image.url ) }}" alt="{{ _.escape( text ) }}" data-jzmdocs-tooltip="{{ _.escape( title ) }}">
                        </div>
                    <# } #>
                    <div class="jzmdocs-content">
                        <# if ( hasLink ) { #>
                            <a href="{{ _.escape( item.link.url ) }}"{{ linkTarget }}{{ linkRel }}>
                                <span class="jzmdocs-text">{{ _.escape( text ) }}</span>
                            </a>
                        <# } else { #>
                            <span class="jzmdocs-text">{{ _.escape( text ) }}</span>
                        <# } #>
                    </div>
                </li>
            <# } ); #>
        </ul>
        <?php
    }
}