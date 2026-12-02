<?php
if (!defined('ABSPATH')) exit;
return array(
    'market-analyst' => array(
        'label' => '股票',
        'title' => '股票手记',
        'description' => '记下这笔持仓的经过',
        'icon' => 'stock',
    ),
    'life-writer' => array(
        'label' => '足迹',
        'title' => '足迹手记',
        'description' => '用照片和沿途记录写游记',
        'icon' => 'wayfarer',
        'attachment' => '添加照片',
        'attachment_icon' => 'photo',
        'fields' => array(
            'place' => array('label' => '我去了哪里', 'placeholder' => '一座城、一条街，或沿途的一站', 'limit' => 120, 'required' => true),
            'time' => array('label' => '什么时候', 'placeholder' => '例如，周末的傍晚', 'limit' => 120),
            'notes' => array('label' => '我记得什么', 'placeholder' => '写下一个留在眼前的画面。', 'rows' => 3, 'limit' => 2300, 'required' => true),
        ),
    ),
);
