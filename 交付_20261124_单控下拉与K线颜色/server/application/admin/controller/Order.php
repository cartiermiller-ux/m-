<?php
namespace app\admin\controller;
use think\Controller;
use think\Db;

class Order extends Base
{
	/**
	 * 产品订单列表
	 * @author lukui  2017-02-15
	 * @return [type] [description]
	 */
	public function orderlist()
	{	
		$pagenum = cache('page');
		$data = input('get.');
		
		//验证搜索数据
		$res = $this->ecickdata($data);
		$where = $res['where'];
		$getdata = $res['getdata'];
		//权限检测
		if($this->otype != 3){
         
		   $uids = myuids($this->uid);
            if(!empty($uids)){
                $where['u.uid'] = array('IN',$uids);
            }
        }

		$order = Db::name('order')->alias('o')->field('o.*,u.username,u.nickname,u.oid as uoid,u.managername')
				->join('__USERINFO__ u','o.uid=u.uid')
				->where($where)->order('oid desc')->paginate($pagenum,false,['query'=> $getdata]);
		//产品
		$pro = Db::name('productinfo')->field('pid,ptitle')->where('isdelete',0)->select();
		//没有数据
		
		if($order->total() == 0){

			$this->assign('noorder',1);
		}
		$daojishiid='';
		$orderlist = $order->items();
		foreach($orderlist as $key => $val)
		{
			if($val['ostaus']=='0')$daojishiid .=$val['oid'].',';
			if($val['is_timing'] == '1'){
				$orderlist[$key]['fee'] = $val['fee'];
			}else{
				$orderlist[$key]['fee'] = $val['fee'];
			}
			
			
			$orderlist[$key]['ploss'] =sprintf('%.6f',$val['ploss']);




			
			$procode= db("productinfo")->where(array('pid'=>$val['pid']))->value('procode');
			if(file_exists("runtime/get/fengkong".$procode.".php"))
			{
				$orderlist[$key]['canlapan'] =1;
			}else
			{
				$orderlist[$key]['canlapan'] = 0;
			}
			
		}
		
		$uid = $this->uid;
		$this->assign('daojishiid',$daojishiid);		
		$this->assign('myuid',$uid);
		$this->assign('orderlist',$orderlist);
		$this->assign('pro',$pro);
		$this->assign('order',$order);
		$this->assign('getdata',$getdata);
		$getdata['display'] = 0;
		$this->assign('jsongetdata',http_build_query($getdata));
		return $this->fetch();
	}

	public function getchance(){
		$uid = $_POST['id'];
		$info = db("userinfo")->where('uid',$uid)->find();
		$info = json_encode($info);
		echo $info;exit;
	}
	
	public function lapan(){
		$pid = $_POST['id'];
		
		$info = db("productinfo")->where('pid',$pid)->find();
		$fengkong= file_get_contents("runtime/get/fengkong".$info['procode'].".php");
		$info['fengkong']=$fengkong;
		
		 if($info['decimal']>=0){
            //平仓价
            $fudian = 1/pow(10,abs($info['decimal']));

        }else{
            $fudian = pow(10,abs($info['decimal']));
        }
        
		
		$info['ptitle']=$info['ptitle']."（浮盈：".$info['code']." USDT/".$fudian."）";
		$info = json_encode($info);
		echo $info;exit;
	}
	
	
	public function edit_lapan(){
		$pid = $_POST['pid'];
		$dianshu = $_POST['dianshu'];
		if(empty($pid)||empty($dianshu))
		{
			$ret = array('stute'=>2,'msg'=>'参数错误，请重新输入');
		}
		
		if(!is_numeric($dianshu))
		{
			$ret = array('stute'=>2,'msg'=>'参数错误，请输入数字！');
		}
		$info = db("productinfo")->where('pid',$pid)->find();
		
		
		$file = fopen("runtime/get/fengkong".$info['procode'].".php","w");
		$ok = fwrite($file,$dianshu);
		fclose($file);
		// 拉盘后立即触发一次完整行情，让价格/K线马上生效，避免“订单点位与行情不一致”
		try { @file_get_contents('http://nginx/index/getdata/get'); } catch (\Throwable $e) { }
		if($ok)
		{
			$ret = array('stute'=>1,'msg'=>"OK");
		}else
		{
			$ret = array('stute'=>2,'msg'=>"操作失败");
		}

		$ret = json_encode($ret);
		echo $ret;exit;
	}

	/**
	 * 2026-11-24 新增：持仓订单设置止盈/止损（%）
	 * 自动平仓金额 = 保证金 × 百分比；行情 tick 命中后系统自动平仓
	 */
	public function setstop(){
		$oid = (int)input('post.oid');
		$win = (float)input('post.stop_win');
		$loss = (float)input('post.stop_loss');
		$order = db('order')->where('oid',$oid)->find();
		if(!$order){
			echo json_encode(array('stute'=>2,'msg'=>'订单不存在'));exit;
		}
		if($order['ostaus'] == 1){
			echo json_encode(array('stute'=>2,'msg'=>'订单已平仓，不能再设置'));exit;
		}
		if($win < 0) $win = 0; if($win > 100) $win = 100;
		if($loss < 0) $loss = 0; if($loss > 100) $loss = 100;
		db('order')->where('oid',$oid)->update(array('stop_win'=>$win,'stop_loss'=>$loss));
		echo json_encode(array('stute'=>1,'msg'=>'已设置：止盈 '.$win.'% / 止损 '.$loss.'%，行情到价后系统自动平仓'));exit;
	}
	
	
	public function editchance(){
		if($this->otype==3)
		{
			$uid = $_POST['id'];
			$lv = $_POST['lv']?$_POST['lv']:'0';
			$lv = $lv>=100?'100':$lv;
			$lv = sprintf("%.0f",$lv);
			
			$income_range = $_POST['income_range']?$_POST['income_range']:'0,0';
			
			$garbage = strstr($income_range, ","); 
			
			$incomearray = explode("," ,$income_range);
			if($garbage == true && $incomearray[0]>=0&& $incomearray[1]>=0) 
			{ 
			// 数据库插入代码
				$thisdata['income_range']=$income_range; 
				$thisdata['chance']=$lv;
			
				$ids = db('userinfo')->where('uid',$uid)->update($thisdata);
				$ret = array('stute'=>1,'msg'=>'修改成功');
				$ret = json_encode($ret);
				echo $ret;exit;
			}else
			{
				$ret = array('stute'=>0,'msg'=>'点差格式错误，请重新输入！');
				$ret = json_encode($ret);
				echo $ret;exit;
			}
		}elseif($this->otype==101)
		{
			if($this->channelfk==1)
			{
				$uid = $_POST['id'];
				
				if($uid!=$_SESSION['userid'])
				{
					
					
					$lv = $_POST['lv']?$_POST['lv']:'0';
					$lv = $lv>=100?'100':$lv;
					$lv = sprintf("%.0f",$lv);
					$income_range = $_POST['income_range']?$_POST['income_range']:'0,0';
					
				
					$garbage = strstr($income_range, ","); 
					
					$incomearray = explode("," ,$income_range);
					if($garbage == true && $incomearray[0]>=0&& $incomearray[1]>=0) 
					{ 
					// 数据库插入代码
						
						$thisdata['income_range']=$income_range; 
						$thisdata['chance']=$lv;
						$ids = db('userinfo')->where('uid',$uid)->update($thisdata);
						$ret = array('stute'=>1,'msg'=>'修改成功');
						$ret = json_encode($ret);
						echo $ret;exit;
					}else
					{
						$ret = array('stute'=>0,'msg'=>'点差格式错误，请重新输入！');
						$ret = json_encode($ret);
						echo $ret;exit;
					}
				}else
					{
						$ret = array('stute'=>0,'msg'=>'您不能修改自己的概率！');
						$ret = json_encode($ret);
						echo $ret;exit;
					}
				
				
			}
			
		}
		
		
		
		
		
	}
	
	public function daojishi(){
		$id = $_POST['daojishiid'];
		$time = time();
		
		$where['oid'] = array('in',rtrim($id,','));	
				
		//$where['selltime'] =['egt',$time];
		$list = db('order')->field('oid,selltime,pid,sellprice,ploss,ostaus,buyprice,system,is_timing,ostyle,endloss,fee,onumber,code,chicang')->where($where)->select();
		
		
	$fp = fopen('list.txt','w+'); fwrite($fp,var_export($list,true)); fclose($fp);
		
		foreach($list as $key => $val){
            $price = db('productdata')->field('Price')->where("pid=".$val['pid'])->find();

		    if($val['ostaus']==1){
                $list[$key]['endtime'] = '<span style="color:red">结束</span>';

                if($val['buyprice']>$val['sellprice']){
                    $list[$key]['sellprice'] = '<span style="color:#2fb44e">'.$val['sellprice']."</span>";
                }else{
                    $list[$key]['sellprice'] = '<span style="color:#ed0000">'.$val['sellprice']."</span>";
                }

                if($val['ploss']>0){
                    $list[$key]['ploss'] = '<span style="color:red">'.sprintf('%.6f',$val['ploss'])."</span>";
                }else{
                    $list[$key]['ploss'] = '<span style="color:green">'.sprintf('%.6f',$val['ploss'])."</span>";
                }


                if($val['is_timing']==1){
                    if($val['system']==1){
                        $list[$key]['pingcang'] = "系统平仓";
                    }else{
                        $list[$key]['pingcang'] = "自由平仓";
                    }

                }else{
                    $list[$key]['pingcang'] = "已平仓";
                }



            }else{

                if($val['is_timing']==1){

                    $list[$key]['endtime'] = '<span style="color:red">进行中</span>';
                    if($val['buyprice']>$price['Price']){
                        $list[$key]['sellprice'] = '<span style="color:#2fb44e">'.$price['Price']."</span>";
                    }else{
                        $list[$key]['sellprice'] = '<span style="color:#ed0000">'.$price['Price']."</span>";
                    }




                    $code = db('productinfo')->field('code,decimal,numprice,procode')->where("pid=".$val['pid'])->find();
                    $code['code'] = $val['code'];

                    if($code['decimal']>=0){
                        //平仓价
                        $enter = sprintf("%.".$code['decimal']."f",$price['Price']);
                        //入仓价
                        $flat = sprintf("%.".$code['decimal']."f",$val['buyprice']);
                        //求小数精确数值
                       // $point = ($enter*pow(10,$code['decimal']))-($flat*pow(10,$code['decimal']));

                        $point = sprintf("%.".$code['decimal']."f",$enter - $flat);
                    }else{
                        //平仓价
                        $enter_arr = explode('.',$price['Price']);
                        $enter = substr($enter_arr[0],0,$code['decimal']);
                        //入仓价
                        $flat_arr = explode('.',$val['buyprice']);
                        $flat = substr($flat_arr[0],0,$code['decimal']);
                        $point = $enter - $flat;
                    }

                    $range = $point*$val['chicang'];
                    
                    //$range = $point*$code['code']*$val['chicang'];

                    if($val['ostyle']==0)
                    {
                        if($range>0){
                            $list[$key]['ploss'] = '<span style="color:red">'.sprintf('%.6f',$range)."</span>";
                        }else{
                            $list[$key]['ploss'] = '<span style="color:green">'.sprintf('%.6f',$range)."</span>";
                        }
                    }else{
                        if($range>0){
                            $list[$key]['ploss'] = '<span style="color:green">-'.sprintf('%.6f',$range)."</span>";
                        }else{
                            $list[$key]['ploss'] = '<span style="color:red">'.sprintf('%.6f',abs($range))."</span>";
                        }
                    }







                }else{
                    $endtime = $val['selltime']-$time;
                    if($endtime>=1){
                        $list[$key]['endtime'] = '<span style="color:green">'.$endtime."</span>";
                    }
                    else{
                        $list[$key]['endtime'] = '<span style="color:red">结束</span>';
                    }


                    if($val['buyprice']>$price['Price']){
                        $list[$key]['sellprice'] = '<span style="color:#2fb44e">'.$price['Price']."</span>";
                    }else{
                        $list[$key]['sellprice'] = '<span style="color:#ed0000">'.$price['Price']."</span>";
                    }

                    $order_cha = round(floatval($price['Price'])-floatval($val['buyprice']),6);


                    if($val['ostyle']==0)
                    {
                        if($order_cha > 0)
                        {  //盈利
                            $yingli = $val['fee']*($val['endloss']/100);
                        }
                        elseif($order_cha < 0)
                        {	//亏损
                            $yingli = -1*$val['fee'];
                        }
                        else
                        {		//无效
                            $yingli = 0;
                        }
                    }else{

                        if($order_cha < 0)
                        {  //盈利
                            $yingli = $val['fee']*($val['endloss']/100);
                        }
                        elseif($order_cha > 0)
                        {	//亏损
                            $yingli = -1*$val['fee'];
                        }
                        else
                        {		//无效
                            $yingli = 0;

                        }

                    }

                    if($yingli>0){
                        $list[$key]['ploss'] = '<span style="color:red">'.sprintf('%.6f',$yingli)."</span>";
                    }else{
                        $list[$key]['ploss'] = '<span style="color:green">'.sprintf('%.6f',$yingli)."</span>";
                    }



                }

            }




		}
		if($list){
			$info = json_encode($list);
			print_r($info);exit;
		}
	}

	/**
	 * 平仓日志
	 * @author lukui  2017-02-15
	 * @return [type] [description]
	 */
	public function orderlog()
	{
		$pagenum = cache('page');
		$where = array();
		$getdata = array();
		$data = input('get.');
		//用户名称、id、手机、昵称
		if(isset($data['username']) && !empty($data['username'])){
			$where['username|u.uid|utel|nickname'] = array('like','%'.$data['username'].'%');
			$getdata['username'] = $data['username'];
		}

		//时间搜索
		if(isset($data['starttime']) && !empty($data['starttime'])){
			if(!isset($data['endtime']) || empty($data['endtime'])){
				$data['endtime'] = date('Y-m-d H:i:s',time());
			}
			$where['time'] = array('between time',array($data['starttime'],$data['endtime']));
			$getdata['starttime'] = $data['starttime'];
			$getdata['endtime'] = $data['endtime'];
		}

		//盈亏
		if(isset($data['ploss']) && !empty($data['ploss'])){
			if ($data['ploss'] == 1) { //赢利
				$where['addpoint'] = array('>',0);
			}
			if ($data['ploss'] == 2) { //亏损
				$where['addpoint'] = array('<=',0);
			}
			
			$getdata['ploss'] = $data['ploss'];
		}

		//权限检测
		if($this->otype != 3){
         
		   $uids = myuids($this->uid);
            if(!empty($uids)){
                $where['u.uid'] = array('IN',$uids);
            }
        }

        if(isset($data['doble']) && !empty($data['doble'])){
        	$sql = 'select * from wp_order_log
                where oid in (select   oid from   wp_order_log group by   oid having count(oid) > 1) and uid='.trim($data['username']);
        	$orderlog =  Db::query($sql);
        	$this->assign('doble',1);
        }else{
        	$orderlog = Db::name('order_log')->alias('ol')->field('ol.*,u.username,u.nickname,u.oid as uoid')
				->join('__USERINFO__ u','ol.uid=u.uid')
				->where($where)->order('id desc')->paginate($pagenum,false,['query'=> $getdata]);
        }
        $uid = $this->uid;
		$prousername =Db::name('userinfo') -> where('uid',$uid)->find();
		$this->assign('prousername',$prousername);
		$this->assign('orderlog',$orderlog);
		$this->assign('getdata',$getdata);
		$this->assign('doble',0);
		return $this->fetch();
	}

	/**
	 * 订单详情
	 * @author lukui  2017-02-15
	 * @return [type] [description]
	 */
	public function orderinfo()
	{
		$oid = input('param.oid');
		
		if(!$oid){
			$this->redirect('order/orderlist');
		}
		$where['o.oid'] = $oid;
		$order = Db::name('order')->alias('o')->field('o.*,u.username,u.nickname,u.oid as uoid,u.usermoney,u.portrait')
				->join('__USERINFO__ u','o.uid=u.uid')
				->where($where)->order('oid desc')->find();

		if($this->otype != 3){
         
		   $uids = myuids($this->uid);
           if(!in_array($order['uid'],$uids)){
           		$this->error("无权查看！");
           }
        }

		
		$this->assign($order);
		return $this->fetch();
	}

	/**
	 * 2026-11-24 新增：订单单控操作页（拉盘 / 止盈止损 / 强平）
	 */
	public function control()
	{
		$oid = input('param.oid');
		if(!$oid){
			$this->redirect('order/orderlist');
		}
		$order = Db::name('order')->alias('o')->field('o.*,u.username,u.nickname,u.usermoney,u.portrait')
			->join('__USERINFO__ u','o.uid=u.uid')->where('o.oid',$oid)->find();
		if(!$order){
			$this->error('订单不存在');
		}
		if($this->otype != 3){
			$uids = myuids($this->uid);
			if(!in_array($order['uid'],$uids)){
				$this->error('无权查看！');
			}
		}
		$pro = Db::name('productinfo')->where('pid',$order['pid'])->find();
		$pros = Db::name('productinfo')->alias('pi')
			->field('pi.pid,pi.ptitle,pi.procode,pd.Price')
			->join('__PRODUCTDATA__ pd','pd.pid=pi.pid','LEFT')
			->where('pi.isdelete',0)->order('pi.pid asc')->select();
		$this->assign('order',$order);
		$this->assign('pro',$pro);
		$this->assign('pros',$pros);
		return $this->fetch();
	}

	/**
	 * 2026-11-24 新增：行情控制页（所有产品下拉选择：外汇/加密/期货等）
	 */
	public function market()
	{
		$pros = Db::name('productinfo')->alias('pi')
			->field('pi.pid,pi.ptitle,pi.procode,pi.cid,pd.Price,pd.Open')
			->join('__PRODUCTDATA__ pd','pd.pid=pi.pid','LEFT')
			->where('pi.isdelete',0)
			->order('pi.pid asc')
			->select();
		$this->assign('pros',$pros);
		return $this->fetch();
	}

	/**
	 * 2026-11-24 新增：渐变拉盘（行情剧本）
	 * 输入目标价 + 时长（分钟），价格在时长内平滑走到目标价，到时自动停止
	 */
	public function setgoal()
	{
		$pid = (int)input('post.pid');
		$target = (float)input('post.target');
		$minutes = (float)input('post.minutes');
		$pro = db('productinfo')->where('pid', $pid)->find();
		if(!$pro){
			echo json_encode(array('stute'=>2,'msg'=>'产品不存在'));exit;
		}
		if($target <= 0){
			echo json_encode(array('stute'=>2,'msg'=>'目标价必须大于 0'));exit;
		}
		if($minutes < 1 || $minutes > 120){
			echo json_encode(array('stute'=>2,'msg'=>'时长请填 1~120 分钟'));exit;
		}
		$row = db('productdata')->where('pid', $pid)->find();
		$current = $row ? (float)$row['Price'] : 0;
		if($current <= 0){
			echo json_encode(array('stute'=>2,'msg'=>'当前价格异常，无法开始'));exit;
		}
		$code = str_replace(array('/','\\'), '_', $pro['procode']);
		@mkdir('runtime/get', 0777, true);
		$goal = array(
			'pid' => $pid,
			'procode' => $pro['procode'],
			'startprice' => $current,
			'target' => $target,
			'starttime' => time(),
			'endtime' => time() + (int)round($minutes * 60),
			'minutes' => $minutes,
			'create_by' => 'admin'
		);
		file_put_contents('runtime/get/goal_' . $code . '.php', json_encode($goal));
		echo json_encode(array('stute'=>1,'msg'=>'已开始渐变：当前价 '.$current.' → 目标价 '.$target.'，时长 '.$minutes.' 分钟'));exit;
	}

	public function getgoal()
	{
		$pid = (int)input('post.pid');
		$pro = db('productinfo')->where('pid', $pid)->find();
		if(!$pro){ echo json_encode(array('stute'=>2,'msg'=>'产品不存在'));exit; }
		$code = str_replace(array('/','\\'), '_', $pro['procode']);
		$file = 'runtime/get/goal_' . $code . '.php';
		$row = db('productdata')->where('pid', $pid)->find();
		$current = $row ? (float)$row['Price'] : 0;
		if(!file_exists($file)){
			echo json_encode(array('stute'=>0,'running'=>0,'current'=>$current));exit;
		}
		$goal = json_decode(@file_get_contents($file), true);
		if(!is_array($goal)){
			echo json_encode(array('stute'=>0,'running'=>0,'current'=>$current));exit;
		}
		$left = (int)$goal['endtime'] - time();
		if($left < 0) $left = 0;
		echo json_encode(array(
			'stute'=>1,'running'=>($left>0?1:0),'current'=>$current,
			'target'=>$goal['target'],'startprice'=>$goal['startprice'],
			'left'=>$left,'minutes'=>$goal['minutes']
		));exit;
	}

	public function stopgoal()
	{
		$pid = (int)input('post.pid');
		$pro = db('productinfo')->where('pid', $pid)->find();
		if(!$pro){ echo json_encode(array('stute'=>2,'msg'=>'产品不存在'));exit; }
		$code = str_replace(array('/','\\'), '_', $pro['procode']);
		$file = 'runtime/get/goal_' . $code . '.php';
		if(file_exists($file)) @unlink($file);
		echo json_encode(array('stute'=>1,'msg'=>'已停止渐变拉盘'));exit;
	}

	/**
	 * 订单统计
	 * @author lukui  2017-02-15
	 * @return [type] [description]
	 */

	public function ordersta()
	{
		$data = input('post.');
		
		//验证搜索数据
		$res = $this->ecickdata($data);
		
		$where = $res['where'];
		if(isset($where['o.oid'])){
			$where['ol.oid'] = $where['o.oid'];
			unset($where['o.oid']);
		}
		$getdata = $res['getdata'];
		if($this->otype != 3){
            $uids = myuids($this->uid);
            if(!empty($uids)){
                $where['ol.uid'] = array('IN',$uids);
            }
        }

		$ordersta = Db::name('order')->alias('ol')->field('SUM(ploss) as ploss,SUM(fee) as fee')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->select();
		//盈亏统计
		$resdata['profit'] = $ordersta['0']['ploss']?$ordersta['0']['ploss']:0;
		//委托金额
		$resdata['fee'] = $ordersta['0']['fee']?$ordersta['0']['fee']:0;
		//交易手数
		$ordersta = Db::name('order')->alias('ol')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->count();
		$resdata['count'] = $ordersta;
		//无效金额
		$where['ostaus'] = 1;
		if(!isset($data['ploss'])){
			$where['ploss'] = 0;
		}
		if(isset($data['ploss']) && ($data['ploss'] == 1 || $data['ploss'] == 2)){
			$ordersta = 0;
		}else{
			$ordersta = Db::name('order')->alias('ol')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->sum('fee');
		}
		$resdata['invalid_fee'] = $ordersta?$ordersta:0;
		//有效金额
		$where['ostaus'] = 1;
		if(!isset($data['ploss'])){
			$where['ploss'] = array('neq',0);
		}
		
		if(isset($data['ploss']) && $data['ploss'] == 3){
			$ordersta = 0;
		}else{
			$ordersta = Db::name('order')->alias('ol')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->sum('fee');
		}
		$resdata['valid_fee'] = $ordersta?$ordersta:0;
		//建仓金额
		$where['ostaus'] = 0;
		$ordersta = Db::name('order')->alias('ol')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->sum('fee');
		$resdata['now_fee'] = $ordersta?$ordersta:0;

		//手续费
		unset($where['ploss']);
		unset($where['ostaus']);
		$resdata['valid_shouxu'] = Db::name('order')->alias('ol')->join('__USERINFO__ u','ol.uid=u.uid')->where($where)->sum('sx_fee');
		if(!$resdata['valid_shouxu']) $resdata['valid_shouxu']=0;
		
		
		return $resdata;
	}

	/**
	 * 订单搜索数据验证
	 * @author lukui  2017-02-16
	 * @param  [type] $data [description]
	 * @return [type]       [description]
	 */
	public function ecickdata($data)
	{
		
		$where = array();
		$getdata = array();
		//订单id/编号
		if(isset($data['orderid']) && !empty($data['orderid'])){
			$where['o.oid|orderno'] = array('like','%'.$data['orderid'].'%');
			$getdata['oid'] = $data['orderid'];
		}

		//用户名称、id、手机、昵称
		if(isset($data['username']) && !empty($data['username'])){
			if(!isset($data['stype'])) $data['stype'] = 1;
			if($data['stype'] == 1){
				$where['username|u.uid|utel|nickname'] = array('like','%'.$data['username'].'%');
			}
			if($data['stype'] == 2){
				$puid = db('userinfo')->where(array('username'=>$data['username']))->whereOr('utel',$data['username'])->value('uid');
				if(!$puid) $puid = 0;
				$where['u.oid'] = $puid;
			}
			$getdata['username'] = $data['username'];
			$getdata['stype'] = $data['stype'];

			
		}

		//时间搜索
		if(isset($data['starttime']) && !empty($data['starttime'])){
			if(!isset($data['endtime']) || empty($data['endtime'])){
				$data['endtime'] = date('Y-m-d H:i:s',time());
			}
			
			if($data['ttype'] == 1){
				$where['buytime'] = array('between time',array($data['starttime'],$data['endtime']));
			}
			if($data['ttype'] == 2){
				$where['selltime'] = array('between time',array($data['starttime'],$data['endtime']));
			}
			
			$getdata['starttime'] = $data['starttime'];
			$getdata['endtime'] = $data['endtime'];
			$getdata['ttype'] = $data['ttype'];
		}
		
		//涨跌
		if(isset($data['ostyle']) && !empty($data['ostyle'])){
			$where['ostyle'] = $data['ostyle']-1;
			$getdata['ostyle'] = $data['ostyle'];
		}

		//盈亏
		if(isset($data['ploss']) && !empty($data['ploss'])){
			if ($data['ploss'] == 1) { //赢利
				$where['ploss'] = array('>',0);
			}
			if ($data['ploss'] == 2) { //亏损
				$where['ploss'] = array('<',0);
			}
			if ($data['ploss'] == 3) { //无效
				$where['ploss'] = array('=',0);
			}
			$getdata['ploss'] = $data['ploss'];
		}

		//产品
		if(isset($data['pid']) && !empty($data['pid'])){
			$where['pid'] = $data['pid'];
			$getdata['pid'] = $data['pid'];
		}

		//状态
		if(isset($data['ostaus']) && !empty($data['ostaus'])){
			$where['ostaus'] = $data['ostaus']-1;
			$getdata['ostaus'] = $data['ostaus'];
		}
		//特定oid
		if(isset($data['oid']) && !empty($data['oid'])){
			$where['o.oid'] = $data['oid'];
			$getdata['oid'] = $data['oid'];
		}
		if (empty($where)) {
			$times['starttime'] = strtotime("-7 day");
			//$times['starttime'] = strtotime(date("Y").'-'.date("m").'-'.date("d").' 00:00:00');
			$times['endtime'] = strtotime(date("Y").'-'.date("m").'-'.date("d").' 24:00:00');
    		$where['buytime'] = array('between time',array($times['starttime'],$times['endtime']));
		}



		$res['where'] = $where;
		$res['getdata'] = $getdata;
		return $res;
	}

	
	/**
	 * 我的对冲
	 * @return [type] [description]
	 */
	public function myallot()
	{
		
		$map['uid'] = 2;
		$getdata = array();
		$pagenum = cache('page');

		$list = db('allot')->where($map)->order('id desc')->paginate($pagenum,false,['query'=> $getdata]);
		
		$this->assign('list',$list);
		$this->assign('getdata',$getdata);
		$this->assign('jsongetdata',http_build_query($getdata));
		return $this->fetch();

	}


	public function dankong()
	{
		
		$data = input('post.');
		$order = db('order')->where('oid',$data['oid'])->find();
		
		if($this->otype == 3){
		    if($order['ostaus'] == 1){
			return WPreturn('此单已平仓',-1);
    		}
    		$ids = db('order')->update($data);
    		if($ids){
    			return WPreturn('操作成功',1);
    		}else{
    			return WPreturn('操作失败',-1);
    		}
		}else if($this->otype == 101){
		    
		    if($this->channelfk==0){
		        	return WPreturn('您无权操作',-1);
		    }else{
		        
		        if($_SESSION['userid']==$order['uid']){
		            return WPreturn('您无权操作自己的订单',-1);
		        }else{
		            if($order['ostaus'] == 1){
        			return WPreturn('此单已平仓',-1);
            		}
            		$ids = db('order')->update($data);
            		if($ids){
            			return WPreturn('操作成功',1);
            		}else{
            			return WPreturn('操作失败',-1);
            		}
		        }
		        
		    }
		    
		}

	}







}