<?php

namespace app\api\service\external;

use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\service\BaseService;
use think\Db;
use think\Exception;

class LedgerService extends BaseService
{

    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;

    public function __construct()
    {
        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
    }

    /**
     * 账单新增
     * @param array $param
     * @return bool
     * DateTime: 2024-07-31 10:59
     */
    public function save(array $param)
    {

        $time = date('Y-m-d H:i:s');
        Db::startTrans();
        try {
            $ledger = [];

            $actionId = $this->actionModel
                ->where('E_TYPE',$param['TYPE'])
                ->where('NAME',$param['EMP_NO'])
                ->value('ID');

            if (empty($actionId)) {
                $period = [
                    'NAME' => $param['EMP_NO'],
                    'BEGIN_TIME' => $time,
                    'END_TIME' => $time,
                    'DAYS' => 0,
                    'CREATE_TIME' => $time,
                ];
                $periodId = $this->feePeriodModel->insertGetId($period);
                if (!$periodId) {
                    throw new Exception('周期异常');
                }
                //动作
                $action = [
                    'E_ID' => 0,
                    'E_TYPE' => $param['TYPE'],
                    'NAME' => $param['EMP_NO'],
                    'FEE_PERIOD_ID' => $periodId,
                    'CREATE_TIME' => $time,
                ];
                $actionId = $this->actionModel->insertGetId($action);
            }
            if (!$actionId) {
                throw new Exception('费用操作异常');
            }
            //费用台账
            $ledgerArr = $this->feeLedgerModel
                ->where('ACTION_ID', $actionId)
                ->column('ID','BUSI_TYPE');
            foreach ($param['LEDGER'] as $it) {
                if (empty($it['FLAG'])) {
                    continue;
                }
                $dataR = $it['RECORD_DATA'];
                if ($it['FLAG']=='sub' && $it['RECORD_DATA'] > 0) {
                    $dataR = -$it['RECORD_DATA'];
                }

                //存在旧记录
                if (!empty($ledgerArr[$it['BUSI_TYPE']])) {
                    $this->feeLedgerModel
                        ->where('ID',$ledgerArr[$it['BUSI_TYPE']])
                        ->update([
                            'RECORD_DATA' => $dataR,
                            'REMARK' => $it['REMARK'] ?? '',
                            'UPDATE_TIME' => $time,
                        ]);
                } else {
                    $ledger[] = [
                        'E_ID' => 0,
                        'E_TYPE' => $param['TYPE'],
                        'BUSI_TYPE' => $it['BUSI_TYPE'],
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $dataR,
                        'REMARK' => $it['REMARK'] ?? ''
                    ];
                }
            }
            if(!empty($ledger)) {
                $rs0 = $this->feeLedgerModel->saveAll($ledger);
                if (!$rs0) {
                    throw new Exception('账单生成失败');
                }
            }

            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

        return true;
    }

    /**
     * 工号账单查询
     * @param array $param
     * @return array
     * DateTime: 2024-07-31 10:59
     */
    public function ledgerByNo(array $param)
    {
        $list = $this->actionModel
            ->alias('a')
            ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
            ->where('a.E_TYPE', $param['TYPE'])
            ->where('a.NAME', $param['EMP_NO'])
            ->order('a.ID', 'desc')
            ->field('a.ID,a.NAME EMP_NO,fl.BUSI_TYPE,fl.RECORD_DATA,fl.REMARK,fl.CREATE_TIME')
            ->select();

        $LEDGER = [];
        foreach ($list as $it) {
            $flag = $it['RECORD_DATA'] > 0 ? 'add' : 'sub';
            $LEDGER[] = [
                'BUSI_TYPE' => $it['BUSI_TYPE'],
                'FLAG' => $flag,
                'RECORD_DATA' => abs($it['RECORD_DATA']),
                'REMARK' => $it['REMARK'] ?? '',
            ];
        }
        $EMP_NO = reset($list)['EMP_NO'] ?? '';

        return compact('EMP_NO', 'LEDGER');
    }
}