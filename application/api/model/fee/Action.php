<?php

namespace app\api\model\fee;

use think\Model;

/**
 * Class Action
 * @package app\api\model\fee
 */
class Action Extends Model
{

    // 表名
    protected $name = 'action';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

    public $typeMap = [
        'ROOM' => '房间',
        'EMPLOYEE' => '员工',
        'ORGANIZE' => '房间',
    ];
}
