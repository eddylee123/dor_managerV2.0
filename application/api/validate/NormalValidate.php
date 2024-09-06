<?php

namespace app\api\validate;

use think\Validate;

class NormalValidate extends Validate
{

    /**
     * 正则
     */
    protected $regex = ['format' => '[A-Z0-9_\/]+'];

    /**
     * 验证规则
     */
    protected $rule = [
        'id'  => 'require|number|max:11',
        'empNo'  => 'require|max:20',
        'personType' => 'require|max:50',
        'beginTime' => 'require',
        'endTime' => 'require',
        'status' => 'require|max:20',
        'orgId' => 'require|number|max:11',
        'roomType' => 'require|max:20',
        'remark' => 'max:100',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'id.require' => 'ID必须',
        'id.number'     => 'ID格式错误',
        'empNo.require' => '工号必须',
        'empNo.max'     => '工号不能超过20个字符',
        'personType.require' => '人员类型必须',
        'personType.max'     => '人员类型不能超过50个字符',
        'beginTime.require' => '入住时间必须',
        'beginTime.require' => '退宿时间必须',
        'endTime.require' => '入住时间必须',
        'endTime.require' => '退宿时间必须',
        'remark.max'     => '备注不能超过100个字符',
        'status.require' => '状态必须',
        'status.max'     => '状态不能超过20个字符',
        'roomType.require' => '房间类型必须',
        'roomType.max'     => '房间类型不能超过20个字符',
        'orgId.require' => '基地必须',
        'orgId.number'     => '基地格式错误',
        'orgId.max'     => '基地不能超过11个字符',
    ];

    /**
     * 字段描述
     */
    protected $field = [
    ];

    /**
     * 验证场景
     */
    protected $scene = [
        'add' => ['empNo','beginTime','endTime','roomType','orgId'],
    ];


}
