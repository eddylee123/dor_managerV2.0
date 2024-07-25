<?php

namespace app\api\model\config;

use think\Model;

/**
 * Class SubsidyConfig
 * @package app\api\model\config
 */
class SubsidyConfig Extends Model
{

    // 表名
    protected $name = 'subsidy_config';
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
