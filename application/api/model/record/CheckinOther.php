<?php

namespace app\api\model\record;

use think\Model;

/**
 * Class CheckinOther
 */
class CheckinOther Extends Model
{

    // 表名
    protected $name = 'checkin_other';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

}
