<?php

namespace app\api\model\record;

use think\Model;

/**
 * Class CheckinRecord
 * @package app\api\model\record
 */
class CheckinRecord Extends Model
{

    // 表名
    protected $name = 'checkin_record';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

    public $stateMap = [
        'WAIT_CHECKIN' => '待入住',
        'CHECKIN' => '已入住',
        'WAIT_CHECKOUT' => '待退宿',
        'CHECKOUT' => '已退宿',
        'WAIT_CHANGE' => '待换宿',
        'CANCEL' => '取消',
        'DONE' => '结束',
    ];
}
