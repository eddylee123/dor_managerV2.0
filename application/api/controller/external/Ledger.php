<?php
namespace app\api\controller\external;

use app\api\controller\BaseController;
use app\api\service\external\LedgerService;
use app\api\validate\LedgerValidate;

class Ledger extends BaseController
{
    public function _initialize()
    {
        parent::_initialize();
    }

    /**
     * 离职账单新增
     * @return mixed
     * DateTime: 2024-07-31 11:10
     */
    public function leaveLedger()
    {
        $param = $this->Data;
        $param['TYPE'] = 'LEAVE';
        if (empty($param['EMP_NO'])) {
            app_exception('工号不能为空');
        }

        $validate = new LedgerValidate();
        foreach ($param['LEDGER'] as $item) {
            $result = $validate->scene('ledger')->check($item);
            if (!$result) {
                app_exception($validate->getError());
            }
        }

        $rs = LedgerService::instance()->save($param);
        app_response(200, $rs);
    }

    /**
     * 工号账单查询
     * @return mixed
     * DateTime: 2024-07-31 11:11
     */
    public function ledgerByNo()
    {
        $param = $this->Data;
        $param['TYPE'] = 'LEAVE';
        if (empty($param['EMP_NO'])) {
            app_exception('工号不能为空');
        }

        $rs = LedgerService::instance()->ledgerByNo($param);
        app_response(200, $rs);
    }

    /**
     * 账单列表
     * DateTime: 2025/4/1 17:21
     */
    public function ledgerList()
    {
        $param = $this->Data;
        $param['TYPE'] = 'LEAVE';
        $validate = new LedgerValidate();
        $result = $validate->scene('ledger_list')->check($param);
        if (!$result) {
            app_exception($validate->getError());
        }
        $rs = LedgerService::instance()->ledgerList($param);
        app_response(200, $rs);
    }
}