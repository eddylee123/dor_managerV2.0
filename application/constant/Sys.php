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
    ///房间入住状态分组
    const RoomStatusIn = [
        'CHECKIN', //在住
        'WAIT_CHECKOUT', //待退宿
        'WAIT_CHANGE', //待换宿
    ];
    const RoomStatusPreIn = [
        'WAIT_CHECKIN', //待入住
        'CHECKIN', //在住
        'WAIT_CHECKOUT', //待退宿
        'WAIT_CHANGE', //待换宿
    ];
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

    //账目类型
    const ledgerMap = [
        'ELECTRIC_FEE' => '电费扣款',
        'KEY_FEE' => '钥匙扣款',
        'ASSET_FEE' => '资产扣款',
        'CHECK_FEE' => '检查扣款',
        'DORM_STATUS' => '住宿状态',

        'RP_FEE' => '养老扣款',
        'MT_FEE' => '医疗扣款',
        'UM_FEE' => '失业扣款',
        'HF_FEE' => '住房公积金',
        'RAP_FEE' => '奖惩扣款',

        'QD_FEE' => '旷工扣款',
        'UD_FEE' => '急辞工扣款',
        'SH_FEE' => '工衣工鞋扣款',
        'OD_FEE' => '其他扣款',
        'OD_REMARK' => '其他扣款说明',
    ];

    //组织结构
    const Org2Code = [
        '5' =>'01' ,
        '6' => '02',
        '7' => '03',
        '8' => '04',
        '9' => '05',
        '10' => '06',
        '11' => '07',
        '12' => '08',
        '13' => '09',
        '15' => '10',
        '16' => '11',
        '17' => '12',
        '14' => '13',
    ];
}