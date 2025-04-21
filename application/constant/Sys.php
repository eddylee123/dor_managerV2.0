<?php
namespace app\constant;

/**
 * 系统常量配置
 * Class Sys
 * @package app\constant
 */
class Sys
{
    //房间费用记录组
    const RoomFeeLog = ['3','5','6','12','15'];
    //房间费用计算组
    const RoomFeeCal = ['1','2','3','5','6','12','15'];

    const OtherFieldMap = [
        'roomType' => [
            'SHOW_NAME' => '入住房间类型',
            'FIELD_NAME' => 'ROOM_TYPE',
            'FIELD_VALUE' => ''
        ],
        'amount' => [
            'SHOW_NAME' => '收取金额',
            'FIELD_NAME' => 'AMOUNT',
            'FIELD_VALUE' => ''
        ],
        'isPaper' => [
            'SHOW_NAME' => '是否开票',
            'FIELD_NAME' => 'IS_PAPER',
            'FIELD_VALUE' => ''
        ],
        'fiRemark' => [
            'SHOW_NAME' => '财务备注',
            'FIELD_NAME' => 'FI_REMARK',
            'FIELD_VALUE' => ''
        ],
    ];
}