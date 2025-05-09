<?php

namespace app\api\model\emp;

use think\Model;

/**
 * Class EmpBaseInfo
 * @package app\api\model\emp
 */
class EmpBaseInfo Extends Model
{

    protected $connection = 'emp_db';
    // 表名
    protected $name = 'emp_base_info';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = false;
}
