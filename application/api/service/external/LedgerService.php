<?php

namespace app\api\service\external;

use app\api\library\constant\commonConstant;
use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\model\place\PlaceRepair;
use app\api\model\view\LedgerCheckin;
use app\api\service\BaseService;
use think\Db;
use think\Exception;

class LedgerService extends BaseService
{

    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;
    protected $ledgerCheckinModel;
    protected $repairModel;

    public function __construct()
    {
        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
        $this->ledgerCheckinModel = new LedgerCheckin();
        $this->repairModel = new PlaceRepair();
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
//                if ($it['FLAG']=='sub' && $it['RECORD_DATA'] > 0) {
//                    $dataR = -$it['RECORD_DATA'];
//                }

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
        //台账
        $LEDGER = [];
        $list = $this->actionModel
            ->alias('a')
            ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
            ->where('a.E_TYPE', $param['TYPE'])
            ->where('a.NAME', $param['EMP_NO'])
            ->order('a.ID', 'desc')
            ->field('a.ID,a.NAME EMP_NO,fl.BUSI_TYPE,fl.RECORD_DATA,fl.REMARK,fl.CREATE_TIME')
            ->select();

        $electric = 0;
        foreach ($list as $it) {
            $it['BUSI_TYPE'] == 'ELECTRIC_FEE' && $electric = abs($it['RECORD_DATA']);
            $flag = $it['RECORD_DATA'] > 0 ? 'add' : 'sub';
            $LEDGER[] = [
                'BUSI_TYPE' => $it['BUSI_TYPE'],
                'FLAG' => $flag,
                'RECORD_DATA' => abs($it['RECORD_DATA']),
                'REMARK' => $it['REMARK'] ?? '',
            ];
        }
        $mStart = date('Y-m-01 00:00:00');
        $mEnd = date('Y-m-t 23:59:59');
        $EMP_NO = $param['EMP_NO'];
        if ($electric == 0) {
            //电费
            $electric = $this->ledgerCheckinModel
                ->where("PERSON_ID", $param['EMP_NO'])
                ->whereIn("BUSI_TYPE", ['ELECTRIC_OUT'])
//            ->whereIn("BUSI_TYPE", ['ELECTRIC_FEE','ELECTRIC_OUT'])
//            ->whereBetween("END_TIME", [$mStart, $mEnd])
                ->sum('RECORD_DATA');
        }
        //资产扣款
        $repair = $this->repairModel
            ->where('PERSON_ID',$param['EMP_NO'])
            ->whereBetween('CREATE_TIME',[$mStart, $mEnd])
            ->sum('AMOUNT');
        $DORM = [
            'ELECTRIC' => $electric,
            'REPAIR' => $repair,
            'KEYS' => 0,
        ];

        return compact('EMP_NO', 'LEDGER','DORM');
    }

    public function ledgerList(array $param)
    {
        //台账
        $LEDGER = [];
        $ledgerMap = commonConstant::ledgerMap;

        $list = $this->actionModel
            ->alias('a')
            ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
            ->where('a.E_TYPE', $param['TYPE'])
            ->whereIn('a.NAME', $param['EMP_NOS'])
            ->order('a.ID', 'desc')
            ->field('a.ID,a.NAME EMP_NO,fl.BUSI_TYPE,fl.RECORD_DATA,fl.REMARK,fl.CREATE_TIME')
            ->select();

        $eleList = $this->ledgerCheckinModel
            ->field('PERSON_ID,sum(RECORD_DATA) as RECORD_DATA')
            ->whereIn("PERSON_ID", $param['EMP_NOS'])
            ->whereIn("BUSI_TYPE", ['ELECTRIC_OUT'])
            ->group('PERSON_ID')
            ->select();

        $isHandle = false;
        $listGroup = array_group_by($list,'EMP_NO');
        $eleGroup = array_group_by($eleList,'PERSON_ID');
        foreach ($listGroup as $empNo=>$item) {
            foreach ($item as $it) {
                $it['BUSI_TYPE'] == 'ELECTRIC_FEE' && $isHandle = true;
                $LEDGER[$empNo][] = [
                    "fieldLabel" => $ledgerMap[$it['BUSI_TYPE']] ?? '',
                    "fieldName" => $it['BUSI_TYPE'],
                    "fieldValue" => bcdiv($it['RECORD_DATA'], 100,2)
                ];
            }
        }
        if (!$isHandle) {
            //电费
            foreach ($eleGroup as $empNo => $item) {
                foreach ($item as $it) {
                    $LEDGER[$empNo][] = [
                        "fieldLabel" => $ledgerMap['ELECTRIC_FEE'] ?? '',
                        "fieldName" => 'ELECTRIC_FEE',
                        "fieldValue" => bcdiv($it['RECORD_DATA'], 100, 2)
                    ];
                }
            }
        }
        empty($LEDGER) && $LEDGER = (object) [];

        return $LEDGER;
    }
}