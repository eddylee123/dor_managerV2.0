<?php


namespace app\api\validate;


use think\Validate;

class LedgerValidate extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'BUSI_TYPE'  => 'require|alphaDash|max:20',
        'FLAG'  => 'require',
        'RECORD_DATA'  => 'require|number|max:11',
        'REMARK'  => 'max:50',
        'EMP_NOS'  => 'require|array|max:100',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'BUSI_TYPE.require' => '费用类型必须',
        'BUSI_TYPE.alphaDash'     => '费用类型格式有误',
        'BUSI_TYPE.max'     => '费用类型不能超过20个字符',
        'FLAG.require' => '标识值必须',
        'RECORD_DATA.require' => '记录值必须',
        'RECORD_DATA.number'     => '记录值格式错误',
        'RECORD_DATA.max'     => '记录值不能超过11个字符',
        'REMARK.max'     => '说明文字不能超过50个字符',
        'EMP_NOS.require' => '工号必须',
        'EMP_NOS.array'     => '工号数据格式错误',
        'EMP_NOS.max'     => '工号不能超过100个',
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
        'ledger' => ['BUSI_TYPE','FLAG','RECORD_DATA','REMARK'],
        'ledger_list' => ['EMP_NOS'],
    ];
}