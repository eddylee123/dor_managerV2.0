<?php


namespace app\api\service\fee;

use app\api\model\config\Config;
use app\api\model\config\SubsidyConfig;
use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\model\place\Place;
use app\api\model\record\CheckinRecord;
use app\api\service\BaseService;
use app\api\service\user\CheckinService;
use app\constant\Sys;
use think\Db;
use think\Exception;

/**
 * 电费
 * Class ElectricService
 * @package app\api\service\fee
 */
class ElectricService extends BaseService
{
    protected $placeModel;
    protected $checkinModel;
    protected $actionModel;
    protected $configModel;
    protected $subsidyModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;

    public function __construct()
    {
        $this->placeModel = new Place();
        $this->checkinModel = new CheckinRecord();
        $this->actionModel = new Action();
        $this->configModel = new Config();
        $this->subsidyModel = new SubsidyConfig();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
    }

    /**
     * 个人电费计算
     * @param string $orgId
     * @param int $checkId
     * @param int $roomEle
     * @return array
     * DateTime: 2024-06-25 9:48
     */
    public function calPerson(string $orgId,int $checkId, int $roomEle=0)
    {
        //入住记录
        $check = $this->checkinModel
            ->where('ID', $checkId)
            ->field('ID,ROOM_ID,CHECKIN_DATE,PERSON_ID,PERSON_TYPE')
            ->find();
        //宿舍上个结算日
        $roomStart = $this->actionModel
            ->alias('a')
            ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
            ->where('a.E_TYPE', 'ROOM')
            ->where('a.E_ID', $check['ID'])
            ->value('fp.BEGIN_TIME');
        if (!empty($roomStart)) {
            $startTimeStr = date('Y-m-d', strtotime("+1 day",strtotime($roomStart)));
        } else {
            $startTimeStr = date('Y-m-01');
        }
        $endTimeStr = date('Y-m-d 23:59:59');
        try {
            $feeArr = [];
            //员工周期记录
            $period = $this->actionModel
                ->alias('a')
                ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
                ->where('a.E_TYPE', 'EMPLOYEE')
                ->where('a.E_ID', $checkId)
                ->column('fp.END_TIME', 'a.E_ID');
            //房间属性
            $room = $this->placeModel
                ->where('ID', $check['ROOM_ID'])
                ->column('NAME,LINK_TYPE', 'ID');
            //宿舍当前入住记录
            $checkRoom = $this->checkinModel
                ->where('ROOM_ID', $check['ROOM_ID'])
                ->where('STATE', 'CHECKIN')
                ->column('ID,ROOM_ID,CHECKIN_DATE,PERSON_ID,PERSON_TYPE', 'ID');
            $checkGroup = array_group_by($checkRoom, 'ROOM_ID');
            //补贴配置
            $subsidyConf = $this->subsidyModel
                ->where('ORG_ID', $orgId)
                ->where('SUBSIDY_TYPE', 'ELECTRIC')
                ->column('PERSON_LEVEL,QUANTITY,BEGIN_TIME,END_TIME', 'ID');
            $subsidyGroup = array_group_by($subsidyConf, 'PERSON_LEVEL');
            //房间已产生电费
//            $roomFee = $this->actionModel
//                ->alias('a')
//                ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
//                ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
//                ->join('dor_checkin_record cr', 'cr.ID=a.E_ID')
//                ->where('a.E_TYPE', 'EMPLOYEE')
//                ->where('fl.BUSI_TYPE', 'ELECTRIC_FEE')
//                ->where('cr.STATE', 'CHECKOUT')
//                ->where('cr.ROOM_ID', $check['ROOM_ID'])
//                ->where('BEGIN_TIME', '>=', $startTimeStr)
//                ->where('END_TIME', '<=', $endTimeStr)
//                ->sum('fl.RECORD_DATA');
//            $roomFee = $roomFee > 0 ? bcdiv($roomFee, 100, 2) : 0;
            //电费配置
            $eleConfig = $this->configModel->getConf($orgId, 'ELECTRIC_CONFIG');

            foreach ($checkGroup as $roomId => $item) {
                //宿舍电费
                $roomInfo = $room[$roomId] ?? [];
                if (empty($roomInfo)) throw new Exception();

                if (in_array($roomInfo['LINK_TYPE'], Sys::RoomFeeCal)) {
                    foreach ($item as &$it) {
                        if (!empty($period[$it['ID']])) {
                            $pointTimeStr = date('Y-m-d', strtotime("+1 day",strtotime($period[$it['ID']])));
                        } else {
                            $pointTimeStr = $it['CHECKIN_DATE'];
                        }
                        $pointTime = strtotime($pointTimeStr);

                        $it['day'] = get_day($pointTimeStr, $endTimeStr);
                        $it['point'] = $pointTimeStr;
                        //补贴计算
                        $it['subsidy'] = 0;
                        if ($check['PERSON_TYPE'] == 'TEMP_PERSON') {
                            throw new Exception('empty');
                        }
                        $emp = CheckinService::instance()->getEmpCache($it['PERSON_ID']);
                        empty($emp['rankName']) && $emp['rankName'] = '一线员工';

                        if (empty($subsidyGroup[$emp['rankName']])) {
                            throw new Exception('empty');
                        }

                        foreach ($subsidyGroup[$emp['rankName']] as $it1) {
                            $subsidyInt = (int)$it1['QUANTITY'];
                            if (date('md',strtotime($it1['BEGIN_TIME'])) <= date('md',$pointTime) &&
                                date('md',strtotime($it1['END_TIME'])) >= date('md')
                                ) {
                                //未跨周期
                                $monthDays = date('t'); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day($pointTimeStr, $endTimeStr);
                                $it['subsidy'] += bcmul($subsidyDay, $rangeDay, 2);
                            } elseif (date('md',strtotime($it1['BEGIN_TIME'])) <= date('md',$pointTime) &&
                                date('md',strtotime($it1['END_TIME'])) >= date('md',$pointTime) &&
                                date('md',strtotime($it1['END_TIME'])) <= date('md')) {
                                //计算开始周期补贴
                                $monthDays = date('t', $pointTime); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day($pointTimeStr, date('Y-m-t', $pointTime));
                                $it['subsidy'] += bcmul($subsidyDay, $rangeDay, 2);
                            } elseif (date('md',strtotime($it1['BEGIN_TIME'])) >= date('md',$pointTime) &&
                                date('md',strtotime($it1['BEGIN_TIME'])) <= date('md') &&
                                date('md',strtotime($it1['END_TIME'])) >= date('md')) {
                                //计算结束周期补贴
                                $monthDays = date('t'); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day(date('Y-m-01'), $endTimeStr);
                                $it['subsidy'] += bcmul($subsidyDay, $rangeDay, 2);
                            }
                        }
                    }

                    //判断是否一线未住满
                    if (in_array($roomInfo['LINK_TYPE'], ['1', '2'])) {
                        //一线按一元一天
                        $userData = array_filter($item, function ($it2) use ($checkId) {
                            return $it2['ID'] == $checkId;
                        });
                        $userData = reset($userData);
                        $electric = $userData['day'] * 1;
                        $feeArr[] = [
                            'check_id' => $userData['ID'],
                            'person_id' => $userData['PERSON_ID'],
                            'person_type' => $userData['PERSON_TYPE'],
                            'day' => $userData['day'],
                            'begin_time' => $userData['point'],
                            'end_time' => $endTimeStr,
                            'electric' => bcmul(100,$electric),
                            'subsidy' => bcmul(100,$userData['subsidy']),
                            'pay' => bcmul(100,bcsub($electric, bcmul($userData['subsidy'], $eleConfig['ELECTRIC_PRICE'], 2), 2)),
                            'sub' => bcmul(100,bcmul($userData['subsidy'], $eleConfig['ELECTRIC_PRICE'], 2)),
                        ];
                    } else {
                        //总天数
                        $allDay = array_sum(array_column($item, 'day'));
                        //处理电费
                        if (in_array($roomInfo['LINK_TYPE'], ['6', '12'])) {
                            $elePrice = $eleConfig['ELECTRIC_PRICE_OUT'];
                        } else {
                            $elePrice = $eleConfig['ELECTRIC_PRICE'];
                        }
//                        if ($roomFee > 0) {
//                            //周期内房间产生电费减扣
//                            $roomEle -= bcdiv($roomFee, $elePrice, 2);
//                        }

                        if ($roomEle <= 0) {
                            throw new Exception('empty');
                        }
                        //度数平均/天
                        $roomEleDay = bcdiv($roomEle, $allDay, 2);
                        foreach ($item as $it3) {
                            //个人电费
                            $personEle = bcmul($it3['day'],$roomEleDay,2);
                            //个人补贴后电费
                            if (in_array($roomInfo['LINK_TYPE'], ['6', '12'])) {
                                $personEleRel = $personEle;
                            } else {
                                $personEleRel = bcsub($personEle, $it3['subsidy'], 2);
                            }

                            if ($personEleRel <= 0) {
                                //实际费用
                                $feeArr[] = [
                                    'check_id' => $it3['ID'],
                                    'person_id' => $it3['PERSON_ID'],
                                    'person_type' => $it3['PERSON_TYPE'],
                                    'day' => $it3['day'],
                                    'begin_time' => $it3['point'],
                                    'end_time' => $endTimeStr,
                                    'electric' => bcmul(100,$personEle),
                                    'subsidy' => bcmul(100,$it3['subsidy']),
                                    'pay' => 0,
                                    'sub' => 0,
                                ];
                            } else {
                                //实际费用
                                $feeArr[] = [
                                    'check_id' => $it3['ID'],
                                    'person_id' => $it3['PERSON_ID'],
                                    'person_type' => $it3['PERSON_TYPE'],
                                    'day' => $it3['day'],
                                    'begin_time' => $it3['point'],
                                    'end_time' => $endTimeStr,
                                    'electric' => bcmul(100,$personEleRel),
                                    'subsidy' => bcmul(100,$it3['subsidy']),
                                    'pay' => bcmul(100,bcmul($personEleRel, $elePrice, 2)),
                                    'sub' => bcmul(100,bcmul($it3['subsidy'], $elePrice, 2)),
                                ];
                            }
                        }
                    }
                    return $feeArr;
                }
                throw new Exception();
            }

            return $feeArr;
        } catch (Exception $e) {
            return [[
                'check_id' => $check['ID'],
                'person_id' => $check['PERSON_ID'],
                'person_type' => $check['PERSON_TYPE'],
                'day' => get_day($startTimeStr, $endTimeStr),
                'begin_time' => $startTimeStr,
                'end_time' => $endTimeStr,
                'electric' => 0,
                'subsidy' => 0,
                'pay' => 0,
                'sub' => 0,
            ]];
        }
    }

    /**
     * 房间电费计算
     * @param string $orgId
     * @param array $calArr
     * @return string[]
     * DateTime: 2024-06-25 11:16
     */
    public function calRoom(string $orgId, array $calArr)
    {
        try {
            $feeArr = [];
            $roomIds = array_column($calArr, 'ROOM_ID');
            $check = $this->checkinModel
                ->where('STATE', 'CHECKIN')
                ->whereIn('ROOM_ID', $roomIds)
                ->column('ID,ROOM_ID,CHECKIN_DATE,PERSON_ID,PERSON_TYPE', 'ID');
            //员工周期记录
            $checkIds = array_column($check, 'ID');
            $period = $this->actionModel
                ->alias('a')
                ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
                ->where('a.E_TYPE', 'EMPLOYEE')
                ->whereIn('a.E_ID', $checkIds)
                ->column('fp.END_TIME', 'a.E_ID');
            //房间属性
            $room = $this->placeModel
                ->whereIn('ID', $roomIds)
                ->column('NAME,LINK_TYPE', 'ID');
            //补贴配置
            $subsidyConf = $this->subsidyModel
                ->where('ORG_ID', $orgId)
                ->where('SUBSIDY_TYPE', 'ELECTRIC')
                ->column('PERSON_LEVEL,QUANTITY,BEGIN_TIME,END_TIME', 'ID');
            $subsidyGroup = array_group_by($subsidyConf, 'PERSON_LEVEL');
            //电费配置
            $eleConfig = $this->configModel->getConf($orgId, 'ELECTRIC_CONFIG');
            //入住记录分组
            $checkGroup = array_group_by($check, 'ROOM_ID');

            foreach ($calArr as $item) {
                //房间信息
                $roomInfo = $room[$item['ROOM_ID']] ?? [];
                if (empty($roomInfo)) continue;
                //房间已产生电费
//                $roomFee = $this->actionModel
//                    ->alias('a')
//                    ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
//                    ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
//                    ->join('dor_checkin_record cr', 'cr.ID=a.E_ID')
//                    ->where('a.E_TYPE', 'EMPLOYEE')
//                    ->where('fl.BUSI_TYPE', 'ELECTRIC_FEE')
//                    ->where('cr.STATE', 'CHECKOUT')
//                    ->where('cr.ROOM_ID', $item['ROOM_ID'])
//                    ->where('BEGIN_TIME', '>=', $item['BEGIN_TIME'])
//                    ->where('END_TIME', '<=', $item['END_TIME'])
//                    ->sum('fl.RECORD_DATA');
//                $roomFee > 0 && $roomFee = bcdiv($roomFee, 100, 2);

                if (in_array($roomInfo['LINK_TYPE'], ['1', '2', '3', '5', '6', '15'])) {
                    //房间入住记录
                    $roomCheck = $checkGroup[$item['ROOM_ID']] ?? [];
                    if (empty($checkGroup)) continue;

                    foreach ($roomCheck as &$it1) {
                        if (!empty($period[$it1['ID']])) {
                            $pointStr = date('Y-m-d', strtotime("+1 day",strtotime($period[$it1['ID']])));
                        } else {
                            $pointStr = $it1['CHECKIN_DATE'];
                        }
                        $pointTime = strtotime($pointStr);
                        $subTime = strtotime($item['END_TIME']);

                        $it1['day'] = get_day($pointStr, $item['END_TIME']);
                        $it1['point'] = $pointStr;
                        $it1['subsidy'] = 0;
                        //补贴计算
                        if ($it1['PERSON_TYPE'] == 'TEMP_PERSON') continue;
                        $emp = CheckinService::instance()->getEmpCache($it1['PERSON_ID']);
                        empty($emp['rankName']) && $emp['rankName'] = '一线员工';
                        if (empty($subsidyGroup[$emp['rankName']])) continue;

                        $subNum = 0;
                        foreach ($subsidyGroup[$emp['rankName']] as $it2) {
                            $subsidyInt = (int)$it2['QUANTITY'];
                            if (date('md',strtotime($it2['BEGIN_TIME'])) <= date('md',$pointTime) &&
                                date('md',strtotime($it2['END_TIME'])) >= date('md', $subTime)
                            ) {
                                //未跨周期
                                $monthDays = (int)get_day($item['BEGIN_TIME'],$item['END_TIME']); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day(date('Y-m-d',$pointTime), $item['END_TIME']);
                                $subNum += bcmul($subsidyDay, $rangeDay, 2);
                            } elseif (date('md',strtotime($it2['BEGIN_TIME'])) <= date('md',$pointTime) &&
                                date('md',strtotime($it2['END_TIME'])) >= date('md',$pointTime) &&
                                date('md',strtotime($it2['END_TIME'])) <= date('md', $subTime)) {
                                //计算开始周期补贴
                                $monthDays = (int)date('t', $pointTime); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day($pointStr, date('Y-m-t', $pointTime));
                                $subNum += bcmul($subsidyDay, $rangeDay, 2);
                            } elseif (date('md',strtotime($it2['BEGIN_TIME'])) >= date('md',$pointTime) &&
                                date('md',strtotime($it2['BEGIN_TIME'])) <= date('md', $subTime) &&
                                date('md',strtotime($it2['END_TIME'])) >= date('md', $subTime)) {
                                //计算结束周期补贴
                                $monthDays = (int)date('t', $subTime); // 获取当前月份的天数
                                $subsidyDay = bcdiv($subsidyInt, $monthDays, 2); //单日补贴度数
                                $rangeDay = get_day(date('Y-m-01'), $item['END_TIME']);
                                $subNum += bcmul($subsidyDay, $rangeDay, 2);
                            }

                        }
                        $it1['subsidy'] = $subNum;
                    }
                    //总天数
                    $allDay = array_sum(array_column($roomCheck, 'day'));
                    if ($allDay <= 0) continue;
                    //处理电费
                    $roomEle = $item['RECORD_DATA'];
                    if (in_array($roomInfo['LINK_TYPE'], ['6', '12'])) {
                        $elePrice = $eleConfig['ELECTRIC_PRICE_OUT'];
                    } else {
                        $elePrice = $eleConfig['ELECTRIC_PRICE'];
                    }
//                    if ($roomFee > 0) {
//                        //周期内房间产生电费减扣
//                        $roomEle -= bcdiv($roomFee, $eleConfig['ELECTRIC_PRICE'], 2);
//                    }
                    if ($roomEle <= 0) continue;
                    //度数平均/天
                    $roomEleDay = bcdiv($roomEle, $allDay, 2);

                    foreach ($roomCheck as $it3) {
                        //个人电费
                        $personEle = bcmul($it3['day'],$roomEleDay,2);
                        //个人补贴后电费
                        $personEleRel = bcsub($personEle, $it3['subsidy'], 2);
                        if ($personEleRel <= 0) continue;
                        //实际费用
                        $feeArr[] = [
                            'check_id' => $it3['ID'],
                            'person_id' => $it3['PERSON_ID'],
                            'person_type' => $it3['PERSON_TYPE'],
                            'day' => $it3['day'],
                            'begin_time' => $it3['point'],
                            'end_time' => $item['END_TIME'],
                            'electric' => $personEleRel,
                            'subsidy' => $it3['subsidy'],
                            'pay' => bcmul(100,bcmul($personEleRel, $elePrice, 2)),
                            'sub' => bcmul(100,bcmul($it3['subsidy'], $elePrice, 2)),
                        ];
                    }
                }
            }
            return $this->feeHandle($feeArr);
        } catch (Exception $e) {
            app_exception($e->getMessage());
        }
    }


    public function feeHandle(array $feeArr)
    {
        Db::startTrans();
        try {
            foreach ($feeArr as $fee) {
                $ledger = $period = $action = [];
                $time = date('Y-m-d H:i:s');

                //周期是否已存在
                $period = [
                    'NAME' => $fee['person_id'],
                    'BEGIN_TIME' => $fee['begin_time'],
                    'END_TIME' => $fee['end_time'],
                    'DAYS' => $fee['day'],
                    'CREATE_TIME' => $time,
                ];
                $periodId = $this->feePeriodModel->insertGetId($period);

                $action = [
                    'E_ID' => $fee['check_id'],
                    'E_TYPE' => $fee['person_type'] == 'TEMP_PERSON' ? 'VISITOR' : 'EMPLOYEE', //员工
                    'NAME' => $fee['person_id'],
                    'FEE_PERIOD_ID' => $periodId,
                    'CREATE_TIME' => $time,
                ];
                $actionId = $this->actionModel->insertGetId($action);
                if (!$actionId) {
                    throw new Exception('费用操作异常');
                }

                //费用台账
                $ledger[] = [
                    'E_ID' => $action['E_ID'],
                    'E_TYPE' => $action['E_TYPE'],
                    'BUSI_TYPE' => 'ELECTRIC_FEE',
                    'ACTION_ID' => $actionId,
                    'RECORD_DATA' => $fee['pay'],
                    'CREATE_TIME' => $time,
                ];
                if (!empty($fee['sub']) && $fee['sub'] > 0) {
                    //补贴金额记录
                    $ledger[] = [
                        'E_ID' => $action['E_ID'],
                        'E_TYPE' => $action['E_TYPE'],
                        'BUSI_TYPE' => 'ELECTRIC_SUBSIDY',
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $fee['sub'],
                        'CREATE_TIME' => $time,
                    ];
                }

                $rs0 = $this->feeLedgerModel->insertAll($ledger);
                if (!$rs0) {
                    throw new Exception('账单生成失败');
                }

            }
            Db::commit();
            return ['msg'=>'success'];
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

    }

    /**
     * 房间电费新增
     * @param array $room
     * @param string $electric
     * DateTime: 2024-07-19 16:03
     */
    public function eleHandle(array $room, string $electric)
    {
        $time = date('Y-m-d H:i:s');
        $endTimeStr = date('Y-m-d 23:59:59');
        Db::startTrans();
        try {
            $mulEle = bcmul($electric, 100);
            //是否已记录
            $is = $this->actionModel
                ->alias('a')
                ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
                ->where('a.E_TYPE', 'ROOM')
                ->where('a.E_ID', $room['ID'])
                ->where('fl.RECORD_DATA', $mulEle)
                ->value('a.ID');
            if (!empty($is)) return true;
            //宿舍上个结算日
            $roomStart = $this->actionModel
                ->alias('a')
                ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
                ->where('a.E_TYPE', 'ROOM')
                ->where('a.E_ID', $room['ID'])
                ->value('fp.END_TIME');
            if (!empty($roomStart)) {
                $roomStart = date('Y-m-d', strtotime("+1 day", strtotime($roomStart)));
            } else {
                $roomStart = date('Y-m-01');
            }

            //写入数据
            $day = get_day($roomStart, $endTimeStr);
            $period = [
                'NAME' => $room['NAME'],
                'BEGIN_TIME' => $roomStart,
                'END_TIME' => $endTimeStr,
                'DAYS' => $day,
                'CREATE_TIME' => $time,
            ];

            $periodId = $this->feePeriodModel->insertGetId($period);
            if (!$periodId) {
                throw new Exception('费用周期异常');
            }

            $action = [
                'E_ID' => $room['ID'],
                'E_TYPE' => 'ROOM', //员工
                'NAME' => $room['NAME'],
                'FEE_PERIOD_ID' => $periodId,
                'CREATE_TIME' => $time,
            ];
            $actionId = $this->actionModel->insertGetId($action);
            if (!$actionId) {
                throw new Exception('费用操作异常');
            }
            //费用台账
            $ledger = [
                'E_ID' => $action['E_ID'],
                'E_TYPE' => $action['E_TYPE'],
                'BUSI_TYPE' => 'ELECTRIC_NUM',
                'ACTION_ID' => $actionId,
                'RECORD_DATA' => $mulEle,
                'CREATE_TIME' => $time,
            ];

            $rs0 = $this->feeLedgerModel->insert($ledger);
            if (!$rs0) {
                throw new Exception('账单生成失败');
            }

            Db::commit();
            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }
    }

}