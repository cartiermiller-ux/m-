<?php
namespace app\index\controller;
use think\Controller;
use think\Db;
use gateway\Gateway;

class Api extends Controller{

	public function __construct(){
		parent::__construct();
		$this->nowtime = time();
		$minute = date('Y-m-d H:i',$this->nowtime).':00';
		$this->minute = strtotime($minute);
		$this->start_time = mktime(0,0,0,date('m'),date('d'),date('Y'));
		//注意一定是英文逗号，中文逗号会报错
		$this->user_win = array();//指定客户赢利
		$this->user_loss = array();//指定客户亏损
		//K线数据库
		$this->klinedata = db('klinedata');
	}


	
	public function getdate()
	{
		
	}


	/**
	 * 数据风控
	 * @author lukui  2017-06-27
	 * @param  [type] $price [description]
	 * @param  [type] $pro   [description]
	 * @return [type]        [description]
	 */
	public function fengkong($price,$pro)
	{

		$point_low = $pro['point_low'];
		$point_top = $pro['point_top'];

		$FloatLength = getFloatLength($point_top);
		$jishu_rand = pow(10,$FloatLength);

		$point_low = $point_low * $jishu_rand;
		$point_top = $point_top * $jishu_rand;
		$rand = rand($point_low,$point_top)/$jishu_rand;

		$_new_rand = rand(0,10);
		if($_new_rand % 2 == 0){
			$price = $price + $rand;
		}else{
			$price = $price - $rand;
		}
		return $price;
	}




	//curl获取数据
	public function curlfun($url, $params = array(), $method = 'GET')
	{

		$header = array();
		$opts = array(CURLOPT_TIMEOUT => 10, CURLOPT_RETURNTRANSFER => 1, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_HTTPHEADER => $header);

		/* 根据请求类型设置特定参数 */
		switch (strtoupper($method)) {
			case 'GET' :
				$opts[CURLOPT_URL] = $url . '?' . http_build_query($params);
				$opts[CURLOPT_URL] = substr($opts[CURLOPT_URL],0,-1);

				break;
			case 'POST' :
				//判断是否传输文件
				$params = http_build_query($params);
				$opts[CURLOPT_URL] = $url;
				$opts[CURLOPT_POST] = 1;
				$opts[CURLOPT_POSTFIELDS] = $params;
				break;
			default :

		}

		/* 初始化并执行curl请求 */
		$ch = curl_init();
		curl_setopt_array($ch, $opts);
		$data = curl_exec($ch);
		$error = curl_error($ch);
		curl_close($ch);

		if($error){
			$data = null;
		}

		return $data;

	}


	public function textlog($file,$txt)
	{
	   $fp =  fopen($file.'.txt','ab+');
	   fwrite($fp,'-----------'.date('Y-m-d H:i:s').'-----------------');
	   fwrite($fp,"\r\n\r\n\r\n");
	   fwrite($fp,var_export($txt,true));
	   fwrite($fp,"\r\n\r\n\r\n");
	   fclose($fp);
	}

	//三级分销
	public function share_gain($oid){
		$tjj_open = getconf('tjj_open');
		if($tjj_open){
			$tjy_bili = getconf('tjy_bili');
			$rate = explode("|",$tjy_bili);
			$num = count($rate)-1;
			//订单信息
			$map['oid'] = $oid;
			$order = db('order')->where($map)->find();

			if($order['ostaus']==1&&$order['is_win']==1&&$order['ploss']>0){
				$uid = $order['uid'];
				for($i=0;$i<$num;$i++){
					$pid = db('userinfo')->where('uid',$uid)->value('parent_id');

					if($pid){
						$uid = $pid;
						$money = abs($order['ploss'])*((float)$rate[$i]/100);
						
						$otype = db('userinfo')->where('uid',$pid)->value('otype');

						if($money>0&&$otype!=3)
						{
							db('userinfo')->where('uid',$pid)->setInc('usermoney',$money);

							$now = db('userinfo')->where('uid',$pid)->value('usermoney');
							if($order['lang']){
								cookie('think_var', $order['lang']);
							}


							set_price_log($pid,1,$money,\think\Lang::get('ai_tjj'),\think\Lang::get('ai_tjjddid').$oid.')',$oid,$now);

						}
					}
				}
			}
		}
	}

	/**
	 * 全局平仓
	 * @return [type] [description]
	 */
	public function order()
	{

		$nowtime = time();

		$kong_end = getconf('kong_end');
		$kong_end_arr = explode('-',$kong_end );
		if(count($kong_end_arr) == 2)
		{
			$s_rand = rand($kong_end_arr[0],$kong_end_arr[1]);
		}else
		{
			$s_rand = rand(6,12);
		}

		$db_order = db('order');
		$db_userinfo = db('userinfo');
		//订单列表
		$map['ostaus'] = 0;
		$map['selltime'] = array('elt',$nowtime+$s_rand );
		$map['is_timing'] = 0;
		$_orderlist = $db_order->where($map)->order('selltime asc')->limit('0,50')->select();

		$data_info = db('productinfo');

		//风控参数
		$risk = db('risk')->find();

		//此刻产品价格
		$p_map['isdelete'] = 0;
		$pro = db('productdata')->field('pid,Price')->where($p_map)->select();


		$prodata = array();

		foreach ($pro as $k => $v)
		{

			$_pro = cache('nowdata');


			if(!isset($_pro[$v['pid']]))
			{
				$prodata[$v['pid']] = $v['Price'];

				continue;
			}



			//$prodata[$v['pid']] = $this->order_type($_orderlist,$_pro[$v['pid']],$risk,$data_info);
			$isopen = ChickIsOpen($v['pid']);
			if($isopen)
			{
				//$prodata[$v['pid']] = $this->order_type($_orderlist,$v,$risk,$data_info);
				$prodata[$v['pid']] = $this->order_type($_orderlist,$_pro[$v['pid']],$risk,$data_info);

			}



		}

		//订单列表
		$map['ostaus'] = 0;
		$map['selltime'] = array('elt',$nowtime);
		$map['is_timing'] = 0;
		$orderlist = $db_order->where($map)->limit(0,50)->select();

		//exit;
		if(!$orderlist)
		{
			return false;
		}

		//循环处理订单
		$nowtime = time();
		foreach ($orderlist as $k => $v)
		{
			//此刻可平仓价位
			$sellprice = isset($prodata[$v['pid']])?$prodata[$v['pid']]:0;

			if($sellprice <= 0)
			{
				continue;
			}

			if($v['lang']){
				cookie('think_var', $v['lang']);
			}


			//买入价
			$buyprice = $v['buyprice'];
			
			
			
			//单控 赢利
			if($v['kong_type'] == '1' )
			{
			  
			    $proinfo = db("productinfo")->where('pid',$v['pid'])->find();
				//根据现在的价格算出风控点
				$FloatLength = getFloatLength((float)$sellprice);


				if($FloatLength == 0){
					$FloatLength = getFloatLength($proinfo['point_top']);
				}
				$jishu_rand = pow(10,$FloatLength);
			
				$data_rands = db("productinfo")->where('pid',$v['pid'])->value('rands');
				$data_randsLength = getFloatLength($data_rands);
				if($data_randsLength > 0)
				{
					$_j_rand = pow(10,$data_randsLength)*$data_rands;
					$beichushu = pow(10,$data_randsLength);
					$chushu = rand(1,$_j_rand);
					$_s_rand = $chushu/$beichushu ;
				}else{
					$_s_rand = 0;

				}
				$do_rand = $_s_rand;
		
				if($v['ostyle'] == 0 && $nowtime >= $v['selltime'])
				{
					$sellprice = $buyprice + $do_rand;
				}elseif($v['ostyle']==1 && $nowtime >= $v['selltime'])
				{
					$sellprice = $buyprice - $do_rand;
				}
			
    
			}


			//单控 亏损
			if($v['kong_type'] == '2')
			{
			 
                $proinfo = db("productinfo")->where('pid',$v['pid'])->find();
    				//根据现在的价格算出风控点
    				$FloatLength = getFloatLength((float)$sellprice);
    
    
    				if($FloatLength == 0){
    					$FloatLength = getFloatLength($proinfo['point_top']);
    				}
    				$jishu_rand = pow(10,$FloatLength);
    				
    				$data_rands = db("productinfo")->where('pid',$v['pid'])->value('rands');
    				$data_randsLength = getFloatLength($data_rands);
    				if($data_randsLength > 0)
    				{
    					$_j_rand = pow(10,$data_randsLength)*$data_rands;
    					$beichushu = pow(10,$data_randsLength);
    					$chushu = rand(1,$_j_rand);
    					$_s_rand = $chushu/$beichushu ;
    				}else{
    					$_s_rand = 0;
    
    				}
    				$do_rand = $_s_rand;
    				
					if($v['ostyle'] == 0 && $nowtime >= $v['selltime'])
					{
						$sellprice = $buyprice - $do_rand;
					}elseif($v['ostyle']==1 && $nowtime >= $v['selltime'])
					{
						$sellprice = $buyprice + $do_rand;
					}
    				
				
			}

            
            
             if($v['kong_type'] == '0')
			{
			    $info = db("userinfo")->where('uid',$v['uid'])->find();
    			if($info['chance']>0)
    			{
    
    
    				$proinfo = db("productinfo")->where('pid',$v['pid'])->find();
    				//根据现在的价格算出风控点
    				$FloatLength = getFloatLength((float)$sellprice);
    
    
    				if($FloatLength == 0){
    					$FloatLength = getFloatLength($proinfo['point_top']);
    				}
    				$jishu_rand = pow(10,$FloatLength);
    				$beishu_rand = rand(1,10);
    				$data_rands = db("productinfo")->where('pid',$v['pid'])->value('rands');
    				$data_randsLength = getFloatLength($data_rands);
    				if($data_randsLength > 0)
    				{
    					$_j_rand = pow(10,$data_randsLength)*$data_rands;
    					$beichushu = pow(10,$data_randsLength);
    					$chushu = rand(1,$_j_rand);
    					$_s_rand = $chushu/$beichushu ;
    				}else{
    					$_s_rand = 0;
    
    				}
    				$do_rand = $_s_rand;
    				$suc_rand = rand(1,99);
    				if($info['chance']>$suc_rand)
    				{
    					if($v['ostyle'] == 0 && $nowtime >= $v['selltime'])
    					{
    						$sellprice = $buyprice + $do_rand;
    					}elseif($v['ostyle']==1 && $nowtime >= $v['selltime'])
    					{
    						$sellprice = $buyprice - $do_rand;
    					}
    				}
    				else
    				{
    					if($v['ostyle'] == 0 && $nowtime >= $v['selltime'])
    					{
    						$sellprice = $buyprice - $do_rand;
    					}elseif($v['ostyle']==1 && $nowtime >= $v['selltime'])
    					{
    						$sellprice = $buyprice + $do_rand;
    					}
    				}
    
    
    			}
			}

			
			$updata['Price'] = $sellprice;
			db('productdata')->where('pid',$v['pid'])->update($updata);


			$fee = $v['fee'];
			$order_cha = round(floatval($sellprice)-floatval($buyprice),6);
			//买涨
			if($v['ostyle'] == 0 && $nowtime >= $v['selltime'])
			{

				if($order_cha > 0)
				{  //盈利
					$yingli = $v['fee']*($v['endloss']/100);
					$d_map['is_win'] = 1;


					//平仓增加用户金额
                   	$u_add = $yingli + $fee;
                   	$db_userinfo->where('uid',$v['uid'])->setInc('usermoney',$u_add);

                   	//写入日志
                   	$this->set_order_log($v,$u_add);


				}
				elseif($order_cha < 0)
				{	//亏损
					$yingli = -1*$v['fee'];
					$d_map['is_win'] = 2;
					$this->set_order_log($v,0);

				}
				else
				{		//无效
					$yingli = 0;
					$d_map['is_win'] = 3;

					//平仓增加用户金额
                   	$u_add = $fee;
                   	$db_userinfo->where('uid',$v['uid'])->setInc('usermoney',$u_add);
                   	//写入日志
                   	$this->set_order_log($v,$u_add);
				}

				//平仓处理订单
				$d_map['ostaus'] = 1;
				$d_map['sellprice'] = $sellprice;
				$d_map['ploss'] = $yingli;
				$d_map['oid'] = $v['oid'];
				db('order')->update($d_map);
				
				
				$this->share_gain($v['oid']);
				
				$fanorder = GetoneOrder($v['oid']);
				$json['type'] = 'pingcang';
				$json['order'] = $fanorder;
			/*	Gateway::sendToUid($v['uid'],json_encode($json));*/


			}
			elseif($v['ostyle']==1 && $nowtime >= $v['selltime'])
			{//买跌

				if($order_cha < 0)
				{  //盈利
					$yingli = $v['fee']*($v['endloss']/100);
					$d_map['is_win'] = 1;

					//平仓增加用户金额
                   	$u_add = $yingli + $fee;
                   	$db_userinfo->where('uid',$v['uid'])->setInc('usermoney',$u_add);

                   	//写入日志
                   	$this->set_order_log($v,$u_add);
				}
				elseif($order_cha > 0)
				{	//亏损
					$yingli = -1*$v['fee'];
					$d_map['is_win'] = 2;
					$this->set_order_log($v,0);

				}
				else
				{		//无效
					$yingli = 0;
					$d_map['is_win'] = 3;

					//平仓增加用户金额
                   	$u_add = $fee;
                   	$db_userinfo->where('uid',$v['uid'])->setInc('usermoney',$u_add);
                   	//写入日志
                   	$this->set_order_log($v,$u_add);
				}


				//平仓处理订单
				$d_map['ostaus'] = 1;
				$d_map['sellprice'] = $sellprice;
				$d_map['ploss'] = $yingli;
				$d_map['oid'] = $v['oid'];
				$db_order->update($d_map);
				
				$this->share_gain($v['oid']);
				
				$fanorder = GetoneOrder($v['oid']);
				$json['type'] = 'pingcang';
				$json['order'] = $fanorder;
			/*	Gateway::sendToUid($v['uid'],json_encode($json));*/
				
				

			}
			
		}
	}

	public function testorder()
	{
		$this->share_gain(277);
	}

	public function overnight(){
		$retention = getconf('retention');
		$retention = explode('|',$retention);
		$map = array(
			'ostaus'=>0,
			'is_timing'=>1
		);
		$timinglist = db('order')->where($map)->order('buytime asc')->select();
		foreach ($timinglist as $k => $v){
			$isopen = ChickIsOpen($v['pid']);
			if($isopen == 0){
				continue;
			}
			if($v['lang']){
				cookie('think_var', $v['lang']);
			}

			$user_info = db('userinfo')->field('usermoney,level')->where('uid',$v['uid'])->find();
			$time = getdate();
			$night_time = getdate($v['night_time']);
			if(($night_time['year'] == $time['year'] && $night_time['yday'] != $time['yday']) || ($night_time['year'] != $time['year'])){
				if($user_info['level']=='level_zero')
				{
					$gentletownship =$retention[0];
				}elseif($user_info['level']=='level_one')
				{
					$gentletownship =$retention[1];
				}elseif($user_info['level']=='level_two')
				{
					$gentletownship =$retention[2];
				}
				elseif($user_info['level']=='level_three')
				{
					$gentletownship =$retention[3];
				}
				elseif($user_info['level']=='level_four')
				{
					$gentletownship =$retention[4];
				}
				$u_fee = round($v['fee']*$gentletownship/100,2);
				if($user_info['usermoney']>=$u_fee){
					db('userinfo')->where('uid',$v['uid'])->setDec('usermoney',$u_fee);
					$user = array(
						'oid'=>$v['oid'],
						'uid'=>$v['uid']
					);
					$d_map = array(
						'oid' => $v['oid'],
						'night_time' => time()
					);
					db('order')->update($d_map);
					$now = db('userinfo')->where('uid',$v['uid'])->value('usermoney');
					set_price_log($v['uid'],2,$u_fee,\think\Lang::get('ai_gyf'),\think\Lang::get('ai_gyfddud').$v['oid'].')',$v['oid'],$now);

				}else{
					$this->settlement_order($v['pid'],$v['oid'],$v['uid'],$v['buyprice'],$v['fee'],$v['onumber'],$v['ostyle'],1);
					$money = db('user_info')->field('usermoney')->where('uid',$v['uid'])->find();
					if($money['usermoney']>=$u_fee){
						db('userinfo')->where('uid',$v['uid'])->setDec('usermoney',$u_fee);
						$user = array(
							'oid'=>$v['oid'],
							'uid'=>$v['uid']
						);
						$d_map = array(
							'oid' => $v['oid'],
							'night_time' => time()
						);
						db('order')->update($d_map);
						$now = db('userinfo')->where('uid',$v['uid'])->value('usermoney');
						set_price_log($v['uid'],2,$u_fee,\think\Lang::get('ai_gyf'),\think\Lang::get('ai_gyfddud').$v['oid'].')',$v['oid'],$now);
					}
				}
			}
		}
	}
	//产品id、订单id、用户id、入仓价、总费用、手数、方向、
	public function settlement_order($pid,$oid,$uid,$buyprice,$fee,$onumber,$ostyle,$type,$win=0,$loss=0){
		$price = '';
		$code = '';
		$price = db('productdata')->field('Price')->where("pid=".$pid)->find();
		$code = db('productinfo')->field('code,decimal,numprice,procode')->where("pid=".$pid)->find();

		$ord=  db('order')->field('code,chicang,lang')->where("oid=".$oid)->find();
		$code['code'] =  $ord['code'];
		if($ord['lang']){
			cookie('think_var', $ord['lang']);
		}


		if($code['decimal']>=0){
			//平仓价
			$enter = sprintf("%.".$code['decimal']."f",$price['Price']);
			//入仓价
			$flat = sprintf("%.".$code['decimal']."f",$buyprice);
			//求小数精确数值
			//$point = ($enter*pow(10,$code['decimal']))-($flat*pow(10,$code['decimal']));
			$point = sprintf("%.".$code['decimal']."f",$enter - $flat);
		}else{
			//平仓价
			$enter_arr = explode('.',$price['Price']);
			$enter = substr($enter_arr[0],0,$code['decimal']);
			//入仓价
			$flat_arr = explode('.',$buyprice);
			$flat = substr($flat_arr[0],0,$code['decimal']);
			$point = $enter - $flat;
		}
		$umoney = db('userinfo')->where("uid=".$uid)->value('usermoney');







		// $this->textlog('6666',$price);
		//$range = $point*$code['code']*$ord['chicang'];
        $range = $point*$ord['chicang'];
		if($type == 1){
			$user_money = $fee;
			$d_map = array();
			if($ostyle == 0){
				//盈
				if($range>0){
					$total_money = $range+$user_money;
					$d_map['is_win'] = 1;
					db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					$d_map['ploss'] = $range;
				}
				//平
				if($range == 0){
					$total_money = $user_money;
					if($total_money>0){
						db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					}
					$d_map['is_win'] = 3;
					$d_map['ploss'] = 0;
				}
				//亏
				if($range<0){
					$total_money = $user_money - abs($range);
					if($total_money>0){
						db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					}elseif($total_money<0){
                        db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                    }
					$d_map['is_win'] = 2;
					$d_map['ploss'] = $range;
				}
			}
			//买跌
			if($ostyle == 1){
				//盈
				if($range<0){
					$total_money = abs($range)+$user_money;
					$d_map['is_win'] = 1;
					db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					$d_map['ploss'] = abs($range);
				}
				//平
				if($range==0){
					$total_money = $user_money;
					if($total_money>0){
						db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					}
					$d_map['is_win'] = 3;
					$d_map['ploss'] = 0;
				}
				//亏
				if($range>0){
					$total_money = $user_money - $range;
					if($total_money>0){
						db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
					}elseif($total_money<0){
                        db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                    }
					$d_map['is_win'] = 2;
					$d_map['ploss'] = $range*(-1);
				}
			}
			$user_info = array();
			$user_info['oid'] = $oid;
			$user_info['uid'] = $uid;
			//平仓处理订单
			$d_map['ostaus'] = 1;
			$d_map['sellprice'] = $price['Price'];
			$d_map['oid'] = $oid;
			$d_map['selltime'] = time();
			$d_map['endloss'] = abs($range);
			db('order')->update($d_map);
			$total_money = sprintf("%.6f",$total_money);
			$this->set_order_log($user_info,$total_money,1);
			
			$fanorder = GetoneOrder($oid);
			$json['type'] = 'pingcang';
			$json['order'] = $fanorder;
		/*	Gateway::sendToUid($uid,json_encode($json));*/
			
		}else{
		    //系统平仓
			$total_fee = $fee;
			$d_map = array(
				'ostaus' => 1,
				'system' => 1,
				'selltime' => time()
			);
			
			

			//买涨
			if($ostyle == 0){

			    //盈利
				if($range>0){
				    
				    if($win > 0){
				        $stop_win = ($total_fee+$umoney)*$win/100;
				    }else{
				        $stop_win = $total_fee+$umoney;
				    }
					

					//止盈
					if($range>=$stop_win){
						$total_money = $total_fee+$stop_win;

						$user_info = array();
						$user_info['oid'] = $oid;
						$user_info['uid'] = $uid;
						if($total_money>0){
							db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
						}
						//平仓处理订单
						$d_map['sellprice'] = $price['Price'];
						$d_map['ploss'] = $stop_win;
						$d_map['oid'] = $oid;
						$d_map['is_win'] = 1;
						$d_map['endloss'] = abs($stop_win);
						db('order')->update($d_map);
						$total_money = sprintf("%.2f",$total_money);
						$this->set_order_log($user_info,abs($total_money),2);
						
						$fanorder = GetoneOrder($oid);
						$json['type'] = 'pingcang';
						$json['order'] = $fanorder;
					/*	Gateway::sendToUid($uid,json_encode($json));*/
					}
				}
				//亏损
				if($range<0){
				    
				    if($loss>0 && $loss<100){
				        $stop_loss = ($total_fee+$umoney)*$loss/100;
				    }else{
				        $stop_loss = $total_fee+$umoney;
				    }
					

					//止损
					if(abs($range)>=$stop_loss){


                        $total_money = $total_fee-$stop_loss;

                        $user_info = array();
                        $user_info['oid'] = $oid;
                        $user_info['uid'] = $uid;
                        if($total_money>0){
                            db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                        }elseif($total_money<0){
                            db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                        }
                        //平仓处理订单
                        $d_map['sellprice'] = $price['Price'];
                        $d_map['ploss'] = $stop_loss*(-1);
                        $d_map['oid'] = $oid;
                        $d_map['is_win'] = 2;
                        $d_map['endloss'] = abs($stop_loss);
                        db('order')->update($d_map);
                        $total_money = sprintf("%.2f",$total_money);
                        $this->set_order_log($user_info,$total_money,3);
                        
                        $fanorder = GetoneOrder($oid);
						$json['type'] = 'pingcang';
						$json['order'] = $fanorder;
						/*Gateway::sendToUid($uid,json_encode($json));*/
					}
				}
			}
			//买跌
			if($ostyle == 1){
				//盈
				if($range<0){
				    
					if($win > 0){
				        $stop_win = ($total_fee+$umoney)*$win/100;
				    }else{
				        $stop_win = $total_fee+$umoney;
				    }

					if(abs($range)>=$stop_win){
						$total_money = $total_fee+$stop_win;
						$user_info = array();
						$user_info['oid'] = $oid;
						$user_info['uid'] = $uid;
						if($total_money>0){
							db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
						}
						//平仓处理订单
						$d_map['sellprice'] = $price['Price'];
						$d_map['ploss'] = $stop_win;
						$d_map['oid'] = $oid;
						$d_map['is_win'] = 1;
						$d_map['endloss'] = abs($stop_win);
						db('order')->update($d_map);
						$total_money = sprintf("%.2f",$total_money);
						$this->set_order_log($user_info,abs($total_money),2);
						
						$fanorder = GetoneOrder($oid);
						$json['type'] = 'pingcang';
						$json['order'] = $fanorder;
					/*	Gateway::sendToUid($uid,json_encode($json));*/
					}
				}
				//亏
				if($range>0){
				    
					
					
					
					if($loss>0 && $loss<100){
				        $stop_loss = ($total_fee+$umoney)*$loss/100;
				    }else{
				        $stop_loss = $total_fee+$umoney;
				    }
				    

					if(abs($range)>=$stop_loss){
						$total_money = $total_fee-$stop_loss;
						$user_info = array();
						$user_info['oid'] = $oid;
						$user_info['uid'] = $uid;
						if($total_money>0){
							db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
						}elseif($total_money<0){
                            db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                        }
						//平仓处理订单
						$d_map['sellprice'] = $price['Price'];
						$d_map['ploss'] = $stop_loss*(-1);
						$d_map['oid'] = $oid;
						$d_map['is_win'] = 2;
						$d_map['endloss'] = abs($stop_loss);
						db('order')->update($d_map);
						$total_money = sprintf("%.2f",$total_money);
						$this->set_order_log($user_info,$total_money,3);
						
						
						$fanorder = GetoneOrder($oid);
						$json['type'] = 'pingcang';
						$json['order'] = $fanorder;
					/*	Gateway::sendToUid($uid,json_encode($json));*/
					}
				}
			}
		}

	}

	public function timing_free_order(){
	    exit;
		// $map['ostaus'] = 0;
		$map = array(
			'ostaus'=>0,
			'is_timing'=>1
		);
		$timing_order = db('order')->where($map)->select();
		//$this->textlog('2222',$timing_order);
		foreach ($timing_order as $k => $v){


			//$this->textlog('11111',$v);
			if($v){
				$isopen = ChickIsOpen($v['pid']);
				if($isopen == 0){
					continue;
				}
				//$this->textlog('3333',$v);
				$this->settlement_order($v['pid'],$v['oid'],$v['uid'],$v['buyprice'],$v['fee'],$v['onumber'],$v['ostyle'],2,$v['stop_win'],$v['stop_loss']);
			}
		}
	}

	public function free_order(){
		$id = input('post.id');
        $file = request()->file();
        if($file){
            exit(json_encode(array('error'=>\think\Lang::get('ai_cwqdpzx'))));
        }
		$user_id = $_SESSION['uid'];
		$order = db('order')->where("oid=".$id)->find();
		$isopen = ChickIsOpen($order['pid']);
		if($isopen == 0){
			exit(json_encode(array('error'=>\think\Lang::get('ai_xsztbnpc'))));
		}
		if($order['ostaus'] == 1){
			exit(json_encode(array('error'=>\think\Lang::get('ai_gddyjs'))));
		}
		if($user_id>0 && $order['uid'] == $user_id){
			$this->settlement_order($order['pid'],$order['oid'],$order['uid'],$order['buyprice'],$order['fee'],$order['onumber'],$order['ostyle'],1);
			exit(json_encode(array('success'=>\think\Lang::get('ai_pccg'))));
		}else{
			exit(json_encode(array('error'=>\think\Lang::get('ai_pcsb'))));
		}
	}
	/**
	 * 写入平仓日志
	 * @author lukui  2017-07-01
	 * @param  [type] $v        [description]
	 * @param  [type] $addprice [description]
	 */
	public function set_order_log($v,$addprice,$type=0)
	{
		$o_log['uid'] = $v['uid'];
		$o_log['oid'] = $v['oid'];
		$o_log['addprice'] = $addprice;
		$o_log['addpoint'] = 0;
		$o_log['time'] = time();
		$o_log['user_money'] = db('userinfo')->where('uid',$v['uid'])->value('usermoney');
		db('order_log')->insert($o_log);

		//资金日志
		if($type == 4){
			$des = \think\Lang::get('ai_lcf');
		}elseif($type == 5){
			$des = \think\Lang::get('ai_tjj');
		}
		else{
			$des = \think\Lang::get('jzd_pc');
		}



		if($type == 1){
			$info = \think\Lang::get('ai_lhyjypcjs');
		}elseif($type == 2){
			$info = \think\Lang::get('ai_hyjyztpcjs');
		}elseif($type == 3){
			$info = \think\Lang::get('ai_hyjyzspcjs');
		}elseif($type == 4){
			$info = \think\Lang::get('ai_ddlcf');
		}elseif($type == 5){
			$info = \think\Lang::get('ai_tjj');
		}
		else{
			$info = \think\Lang::get('ai_mhyjs');
		}

		if($addprice>=0){
			$leixing = 1;
			$money = $addprice;
		}else{
			$leixing = 2;
			$money = abs($addprice);
		}

		set_price_log($v['uid'],$leixing,$money,$des,$info,$v['oid'],$o_log['user_money']);
	}


	/**
	 * 订单类型
	 * @param  [type] $orders [description]
	 * @return [type]         [description]
	 */
	public function order_type($orders,$pro,$risk,$data_info)
	{


		$_prcie = $pro['Price'];

		$pid = $pro['pid'];
		$thispro = array();		//买此产品的用户


		//此产品购买人数
		$price_num = 0;
		//买涨金额，计算过盈亏比例以后的
		$up_price = 0;
		//买跌金额，计算过盈亏比例以后的
		$down_price = 0;
		//买入最低价
		$min_buyprice = 0;
		//买入最高价
		$max_buyprice = 0;
		//下单最大金额
		$max_fee = 0;
		//指定客户亏损
		$to_win = explode('|',$risk['to_win']);
		$to_win = array_filter(array_merge($to_win,$this->user_win));
		$is_to_win = array();
		//指定客户亏损
		$to_loss = explode('|',$risk['to_loss']);
		$to_loss = array_filter(array_merge($to_loss,$this->user_loss));
		$is_to_loss = array();

		$i = 0;

		foreach ($orders as $k => $v)
		{

			if($v['pid'] == $pid )
			{
				//没炒过最小风控值直接退出price
				if ($v['fee'] < $risk['min_price'])
				{
					//return $pro['Price'];
				}
				$i++;

				//单控 赢利
				if($v['kong_type'] == '1' || $v['kong_type'] == '3')
				{
					$dankong_ying = $v;
					break;
				}


				//单控 亏损
				if($v['kong_type'] == '2')
				{

					$dankong_kui = $v;
					break;
				}


				$info = db("userinfo")->where('uid',$v['uid'])->find();
                if($info['chance'] > 0)
                {
                    if($info['chance'] > mt_rand(1,99))
                    {
                        $dankong_ying = $v;
                        break;
                    }else{
                        $dankong_kui = $v;
                        break;
                    }
                }


				//dump($v['kong_type']);
				//是否存在指定盈利
				if(in_array($v['uid'], $to_win))
				{
					$is_to_win = $v;
					break;

				}
				//是否存在指定亏损
				if(in_array($v['uid'], $to_loss))
				{
					$is_to_loss = $v;
					break;

				}

				//总下单人数
				$price_num++;
				//买涨买跌累加
				if($v['ostyle'] == 0)
				{
					$up_price += $v['fee']*$v['endloss']/100;
				}
				else
				{
					$down_price += $v['fee']*$v['endloss']/100;
				}
				//统计最大买入价与最大下单价
				if($i == 1)
				{
					$min_buyprice = $v['buyprice'];
					$max_buyprice = $v['buyprice'];
					$max_fee = $v['fee'];
				}
				else
				{
					if($min_buyprice > $v['buyprice'])
					{
						$min_buyprice = $v['buyprice'];

					}
					if($max_buyprice < $v['buyprice'])
					{
						$max_buyprice = $v['buyprice'];
					}
					if($max_fee < $v['fee']){
						$max_fee = $v['fee'];
					}
				}
			}

		}

		// if(isset($orders[0]) && isset($max_buyprice)){
		// 	if($orders[0]['buyprice'] > $max_buyprice){
		// 		$max_buyprice = $orders[0]['buyprice'];
		// 	}
		// }
		// if(isset($orders[0]) && isset($min_buyprice)){
		// 	if($orders[0]['buyprice'] < $min_buyprice){
		// 		$min_buyprice = $orders[0]['buyprice'];
		// 	}
		// }



		// if( $pid == 12){


		// dump('$pid:'.$pid);
		// dump('$price_num:'.$price_num);
		// dump('$up_price:'.$up_price);
		// dump('$down_price:'.$down_price);
		// dump('$min_buyprice:'.$min_buyprice);
		// dump('$max_buyprice:'.$max_buyprice);
		// dump('$max_fee:'.$max_fee);

		// }
		$proinfo = $data_info->where('pid',$pro['pid'])->find();
		//根据现在的价格算出风控点
		$FloatLength = getFloatLength((float)$pro['Price']);

		if($FloatLength == 0){
			$FloatLength = getFloatLength($proinfo['point_top']);
		}

		//是否存在指定盈利
		$is_do_price = 0; 	//是否已经操作了价格

		$jishu_rand = pow(10,$FloatLength);
		$beishu_rand = rand(1,10);

		$data_rands = $data_info->where('pid',$pro['pid'])->value('rands');

		$data_randsLength = getFloatLength($data_rands);
		if($data_randsLength > 0){
			$_j_rand = pow(10,$data_randsLength)*$data_rands;
			$_s_rand = rand(1,$_j_rand)/pow(10,$data_randsLength);

		}else{
			$_s_rand = 0;

		}


		$do_rand = $_s_rand;

		//if($pro['pid'] == 12) dump($do_rand);




		//先考虑单控
		if(!empty($dankong_ying) && $is_do_price == 0){ 		//单控 1赢利
			if($dankong_ying['ostyle'] == 0 ){
				$pro['Price'] = $v['buyprice'] + $do_rand;
			}elseif($dankong_ying['ostyle'] == 1 ){
				$pro['Price'] = $v['buyprice'] - $do_rand;
			}
			$is_do_price = 1;
			//echo 1;
		}

		if(!empty($dankong_kui) && $is_do_price == 0){ 		//单控 2亏损
			if($dankong_kui['ostyle'] == 0  ){
				$pro['Price'] = $v['buyprice'] - $do_rand;
			}elseif($dankong_kui['ostyle'] == 1 ){
				$pro['Price'] = $v['buyprice'] + $do_rand;
			}

			//echo 2;
			$is_do_price = 1;
		}

		//指定客户赢利
		if(!empty($is_to_win) && $is_do_price == 0){

			if($is_to_win['ostyle'] == 0 ){
				$pro['Price'] = $v['buyprice'] + $do_rand;
			}elseif($is_to_win['ostyle'] == 1 ){
				$pro['Price'] = $v['buyprice'] - $do_rand;
			}
			$is_do_price = 1;
			////echo 1;
			//echo 3;

		}
		//是否存在指定亏损
		if(!empty($is_to_loss) && $is_do_price == 0){


			if($is_to_loss['ostyle'] == 0 ){
				$pro['Price'] = $v['buyprice'] - $do_rand;
			}elseif($is_to_loss['ostyle'] == 1 ){
				$pro['Price'] = $v['buyprice'] + $do_rand;
			}
			$is_do_price = 1;
			//echo 4;
		}
		//没有任何下单记录
		if($up_price == 0 && $down_price == 0 && $is_do_price == 0){
			$is_do_price = 2;
			//return $pro['Price'];
		}

		//只有一个人下单，或者所有人下单买的方向相同
		if(( ($up_price == 0 && $down_price != 0) || ($up_price != 0 && $down_price == 0) )  && $is_do_price == 0 ){

			//风控参数
			$chance = $risk["chance"];
			$chance_1 = explode('|',$chance);
			$chance_1 = array_filter($chance_1);
			//循环风控参数
			if(count($chance_1) >= 1){
				foreach ($chance_1 as $key => $value) {
					//切割风控参数
					$arr_1 = explode(":",$value);
					$arr_2 = explode("-",$arr_1[0]);
					//比较最大买入价格
					if($max_fee >= $arr_2[0] && $max_fee < $arr_2[1]){
						//得出风控百分比
						if(!isset($arr_1[1])){
							$chance_num = 30;
						}else{
							$chance_num = $arr_1[1];
						}

						$_rand = rand(1,100);
						continue;

					}

				}
			}




			//买涨
			if(isset($_rand) && $up_price != 0){

				if($_rand > $chance_num){	//客损
					$pro['Price'] = $min_buyprice-$do_rand;

					// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
					// 	$pro['Price'] = $_prcie - ($proinfo['point_top'] + rand(100,999)/1000);
					// }

					$is_do_price = 1;
					//echo 5;
				}else{		//客赢
					$pro['Price'] = $max_buyprice+$do_rand;
					// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
					// 	$pro['Price'] = $_prcie + ($proinfo['point_top'] + rand(100,999)/1000);
					// }
					$is_do_price = 1;
					//echo 6;
				}

			}

			if(isset($_rand) && $down_price != 0){

				if($_rand > $chance_num){	//客损
					$pro['Price'] = $max_buyprice+$do_rand;
					// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
					// 	$pro['Price'] = $_prcie + ($proinfo['point_top'] + rand(100,999)/1000);
					// }
					$is_do_price = 1;
					//echo 7;
				}else{		//客赢
					$pro['Price'] = $min_buyprice-$do_rand;
					// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
					// 	$pro['Price'] = $_prcie - ($proinfo['point_top'] + rand(100,999)/1000);
					// }
					$is_do_price = 1;
					//echo 8;
				}

			}



		}


		//多个人下单，并且所有人下单买的方向不相同
		if($up_price != 0 && $down_price != 0  && $is_do_price == 0){

			//买涨大于买跌的
			if ($up_price > $down_price) {
				$pro['Price'] = $min_buyprice-$do_rand;
				// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
				// 	$pro['Price'] = $_prcie - ($proinfo['point_top'] + rand(100,999)/1000);
				// }
				$is_do_price = 1;
				//echo 9;

			}
			//买涨小于买跌的
			if ($up_price < $down_price) {
				$pro['Price'] = $max_buyprice+$do_rand;
				// if( abs($pro['Price'] - $_prcie) > $proinfo['point_top']){
				// 	$pro['Price'] = $_prcie + ($proinfo['point_top'] + rand(100,999)/1000);
				// }
				$is_do_price = 1;
				//echo 10;
			}
			if ($up_price == $down_price) {
				$is_do_price = 2;
			}



		}



		if($is_do_price == 2 || $is_do_price == 0){
			if($pid == 60){
				
				$pro['Price'] = sprintf("%.8f",$this->fengkong($pro['Price'],$proinfo));
			}else{
				$pro['Price'] = $this->fengkong($pro['Price'],$proinfo);
			}
			
		}
		//if( $pid == 12) dump($pro['Price']);

		db('productdata')->where('pid',$pro['pid'])->update($pro);

		//存储k线值
		$k_map['pid'] = $pro['pid'];
		$k_map['ktime'] = $this->minute;


		return $pro['Price'];


	}



	/**
	 * 获取K线数据
	 * @author lukui  2017-07-01
	 * @return [type] [description]
	 */
	public function getkdata($pid=null,$num=null,$interval=null,$isres=null)
	{
		$pid = empty($pid)?input('param.pid'):$pid; //如果$pid为空input('param.pid')否则$pid=$pid
		$num = empty($num)?input('param.num'):$num;
		$num = empty($num)?80:$num;
		$pro = GetProData($pid);
		$all_data = array();
		$res_arr = array();

		if(!$pro){
			exit;
		}

		$interval = empty($interval)?input('param.interval'):$interval;
		$interval = input('param.interval') ? input('param.interval') : 1;
		$nowtime = time().rand(100,999);

		$klength = $interval*60*$num;

		if($klength == 'd') $klength = 1*60*24*$num;
		$k_map['pid'] = $pid;
		$k_map['ktime'] = array('between',array( ($this->nowtime - $klength),$this->nowtime ) );

		//比特币莱特币
		/*if(in_array($pro['procode'],array("eos","btc","ltc","eth","xrp","etc","doge")))
		{
			switch ($interval)
			{
				case '1':
					$datalen = '1min';
					break;
				case '5':
					$datalen = '5min';
					break;
				case '15':
					$datalen ='15min';
					break;
				case '30':
					$datalen ='30min';
					break;
				case '60':
					$datalen = '60min';
					break;
				case 'd':
					$datalen = '1day';
					break;
				case 'w':
    				$datalen = '1week';
    				break;
    				
    				
    					case '4h':
    				$datalen = '4hour';
    				break;
    				
    				
    				
    					case 'y':
    				$datalen = '1mon';
    				break;

				default:
					exit;
					break;
			}


			$geturl ="https://m.sojex.net/market/history/kline?period=".$datalen."&size=".$num."&symbol=".$pro['procode']."usdt";

			$html = $this->curlfun($geturl);
			$html = json_decode($html,true);


			$_data_arr = $html['data'];
			$_data_arr =array_reverse($_data_arr);

			foreach ($_data_arr as $k => $v)
			{
				
				$_son_arr =$v;
				
				$_time = $_son_arr['id'];
				
				$_h = $_son_arr['high'];
				$_l = $_son_arr['low'];
				$_o = $_son_arr['open'];
				$_c = $_son_arr['close'];
				
				$res_arr[] = array($_time,$_o,$_c,$_h,$_l);

			}
			
		

		}*/

		/*elseif(in_array($pro['procode'],array("96","35","36","37" )))
		{*/
            //生成的数据
			if($interval == 1) $table ="min1msg";
			if($interval == 5) $table ="min5msg";
			if($interval == 15) $table ="min15msg";
			if($interval == 30) $table ="min30msg";
			if($interval == 60) $table ="min60msg";
			if($interval == 'd') $table ="oneday";

			$_data_arr = Db::name($table)->where(array('type'=>$pro['procode']))->limit($num)->order('id desc')->select();
			$_data_arr = array_reverse($_data_arr);
			foreach ($_data_arr as $k => $v)
			{

				$_time = $v['mintime'];

				$_h = $v['high'];
				$_l = $v['low'];
				$_o = $v['open'];
				$_c = $v['close'];
				$res_arr[] = array($_time,$_o,$_c,$_h,$_l);

			}

		/*}*/



	    /*elseif(in_array($pro['procode'],array("3","4","5","6","12","13","14","24","25","26","28","29","30","31"))){


			if($interval == 1) $interval =1;
			if($interval == 5) $interval =2;
			if($interval == 15) $interval =3;
			if($interval == 30) $interval =4;
			if($interval == 60) $interval =5;
			if($interval == 'd') $interval =6;

			$geturl = 'https://m.sojex.net/api.do?rtp=CandleStick&type='.$interval.'&qid='.$pro['procode'];

			$html = $this->curlfun($geturl);



			$_arr = explode('[{',$html);
			if(!isset($_arr[1])){
				return;
			}

			if(!empty($_arr[1])){
				$array = explode('}]',$_arr[1]);
			}

		

			$_data_arr = explode('},{',$array[0]);
			$_count = count($_data_arr);
			$_data_arr = array_slice($_data_arr,$_count-$num,$_count);



			foreach ($_data_arr as $k => $v) {

				$_son_arr = explode(',', $v);


				if($interval == 6){
					$tm = explode(':',$_son_arr[7]);

					 $_ktime =  substr($tm[1],1,-1).' 00:00:00';


				}else{

				$_ktime = '2020-'.substr($_son_arr[7],5,-1);


				}

				$_h_arr = explode(':',$_son_arr[1]);
				$_l_arr = explode(':',$_son_arr[2]);
				$_o_arr = explode(':',$_son_arr[0]);
				$_c_arr = explode(':',$_son_arr[3]);

				$_h = substr($_h_arr[1],1,-1);
				$_l = substr($_l_arr[1],1,-1);
				$_o = substr($_o_arr[1],1,-1);
				$_c = substr($_c_arr[1],1,-1);

				$res_arr[] = array(
								strtotime($_ktime),
								$_o,
								$_c,
								$_l,
								$_h,

							);


			}

		}*/

		//新上架品种（或K线曾经被清理过的品种）可能不足 $num 根K线，取实际最后一根对比；
		//若暂无K线则退回当前价，避免 $res_arr[$num-1] 下标越界导致图表接口报错
		$cmp_price = $pro['Price'];
		if(!empty($res_arr)){
			$last_bar = $res_arr[count($res_arr)-1];
			if(isset($last_bar[1]) && is_numeric($last_bar[1])){
				$cmp_price = $last_bar[1];
			}
		}
		if($pro['Price'] < $cmp_price){
			$_state = 'down';
		}else{
			$_state = 'up';
		}
		$all_data['topdata'] = array(
										'topdata'=>$pro['UpdateTime'],
										'now'=>$pro['Price'],
										'open'=>$pro['Open'],
										'lowest'=>$pro['Low'],
										'highest'=>$pro['High'],
										'close'=>$pro['Close'],
										'state'=>$_state
									);

		$all_data['items'] = $res_arr;


		return(json_encode(base64_encode(json_encode($all_data))));

	}




	public function getprodata()
	{
		$pid = input('param.pid');

		$pro = GetProData($pid);


		if(!$pro){
			exit;
		}

		//涨跌幅
		$chajia = round($pro['Price']-$pro['Open'],2);
		$zhangfu = round($chajia/$pro['Price']*100,2);


		// 未登录时下面两个点差变量未定义会触发框架异常（500），先给默认值
		$spread_die = null;
		$spread_zhang = null;

		if(!empty($_SESSION['uid'])){

			$user_info = Db::name('userinfo')->field('income_range')->where('uid',$_SESSION['uid'])->find();

			$buyenter = Db::name('productinfo')->field('decimal,income_range')->where('pid',$pid)->find();

			$newprice_length = getFloatLength($pro['Price']);//小数点位数
			$length_difference = $newprice_length - $buyenter['decimal'];

			$user_ferry = explode(',',$user_info['income_range']);

			if($user_ferry[0]>0||$user_ferry[1]>0)
			{
				$ferry = explode(',',$user_info['income_range']);
			}else
			{

				$ferry = explode(',',$buyenter['income_range']);
			}

			//入仓价
			$digit = sprintf("%.".$buyenter['decimal']."f",$pro['Price']);
			//跌
			$spread_die = $digit - abs($ferry[0]/pow(10,$buyenter['decimal']));
			//涨
			$spread_zhang = $digit + abs($ferry[0]/pow(10,$buyenter['decimal']));
		}




		$topdata = array(
						'topdata'=>$pro['UpdateTime'],
						'now'=>$pro['Price'],
						'open'=>$pro['Open'],
						'lowest'=>$pro['Low'],
						'highest'=>$pro['High'],
						'close'=>$pro['Close'],
						'chajia'=>$chajia,
						'zhangfu'=>$zhangfu,
						'spread_die'=>$spread_die,
						'spread_zhang'=>$spread_zhang,

					);

		exit(json_encode(base64_encode(json_encode($topdata))));
	}




	/**
	 * 分配订单
	 * @return [type] [description]
	 */
	public function allotorder()
	{
		//查找以平仓未分配的订单  isshow字段
		$map['isshow'] = 0;
		$map['ostaus'] = 1;
		$map['selltime'] = array('<',time()-60);
		$list = db('order')->where($map)->limit(0,10)->select();

		if(!$list){
			return false;
		}

		foreach ($list as $k => $v) {
			//分配金额
			$this->allotfee($v['uid'],$v['fee'],$v['is_win'],$v['oid'],$v['ploss'],$v['sx_fee']);
			//更改订单状态
			db('order')->where('oid',$v['oid'])->update(array('isshow'=>1));

		}
		//dump($list);
	}

	//用户id，下单金额，输赢，订单id，盈亏

	public function allotfee($uid,$fee,$is_win,$order_id,$ploss,$sx_fee)
	{
		$userinfo = db('userinfo');
		$allot = db('allot');
		$nowtime = time();

		$user = $userinfo->field('uid,oid')->where('uid',$uid)->find();
		$myoids = myupoid($user['oid']);



		if(!$myoids){
			return;
		}

		//红利
		$_fee = 0;
		//佣金
		$_feerebate = 0;
		//手续费
		$web_poundage = getconf('web_poundage');
		//分配金额
		if($is_win == 1){
			$pay_fee = $ploss;
		}elseif($is_win == 2){
			$pay_fee = abs($ploss);
		}else{
			//20170801 edit
			$pay_fee = 0;
		}

		foreach ($myoids as $k => $v) {

			if($user['oid'] == $v['uid']){	//直接推荐者拿自己设置的比例
			//print_r("4545");exit;

				$_fee = round($pay_fee * ($v["rebate"]/100),2);
				$_feerebate = round($sx_fee * ($v["feerebate"]/100),2);
				echo $_feerebate;

			}else{		//他上级比例=本级-下级比例
				//print_r("1111");exit;
				$_my_rebate = ($v["rebate"] - $myoids[$k-1]["rebate"]);

				if($_my_rebate < 0) $_my_rebate = 0;
				$_fee = round($pay_fee * ( $_my_rebate /100),2);

				$_my_feerebate = ($v["feerebate"]  - $myoids[$k-1]["feerebate"] );
				if($_my_feerebate < 0) $_my_feerebate = 0;
				$_feerebate = round($sx_fee * ( $_my_feerebate /100),2);


			}


			//红利
			if($is_win == 1){	//客户盈利代理亏损
				if($_fee != 0){
					$ids_fee = $userinfo->where('uid',$v['uid'])->setDec('usermoney', $_fee);
				}else{
					$ids_fee = null;
				}

				$type = 2;
				$_fee = $_fee*-1;
			}elseif($is_win == 2){	//客户亏损代理盈利
				if($_fee != 0){
					$ids_fee = $userinfo->where('uid',$v['uid'])->setInc('usermoney', $_fee);
				}else{
					$ids_fee = null;
				}

				$type = 1;
			}elseif($is_win == 3){	//无效订单不做操作
				$ids_fee = null;
			}

			if($ids_fee){
				//余额
				$nowmoney = $userinfo->where('uid',$v['uid'])->value('usermoney');
				set_price_log($v['uid'],$type,$_fee,\think\Lang::get('ai_dc'),\think\Lang::get('ai_xxkhpcdc'),$order_id,$nowmoney);

			}

			//手续费
			if($_feerebate != 0){
				$ids_feerebate = $userinfo->where('uid',$v['uid'])->setInc('usermoney', $_feerebate);
			}else{
				$ids_feerebate = null;
			}

			if($ids_feerebate){
				//余额
				$nowmoney = $userinfo->where('uid',$v['uid'])->value('usermoney');
				set_price_log($v['uid'],1,$_feerebate,\think\Lang::get('ai_khsxf'),\think\Lang::get('ai_xxkhsxf'),$order_id,$nowmoney);

			}

		}

		/*

		foreach ($myoids as $k => $v) {
			//分红利
			if($_fee <= 0){
				continue;
			}

			if($v['rebate'] <= 0 || $v['rebate'] > 100){
				continue;
			}

			//分给我的钱
			$my_fee = round($_fee*(100-$v['rebate'])/100,2);

			if($my_fee <= 0.01){
				continue;
			}


			if($is_win == 1){	//客户盈利代理亏损
				$ids = $userinfo->where('uid',$v['uid'])->setDec('usermoney', $my_fee);
				$type = 2;
				$my_fee = $my_fee*-1;
			}elseif($is_win == 2){	//客户亏损代理盈利

				$ids = $userinfo->where('uid',$v['uid'])->setInc('usermoney', $my_fee);
				$type = 1;
			}elseif($is_win == 3){	//无效订单不做操作
				$ids = null;
			}
			//余额
			$nowmoney = $userinfo->where('uid',$v['uid'])->value('usermoney');

			if($ids){
				$_data['is_win'] = $is_win;
				$_data['time'] = $nowtime;
				$_data['uid'] = $v['uid'];
				$_data['order_id'] = $order_id;
				$_data['my_fee'] = $my_fee;
				$_data['nowmoney'] = $nowmoney;
				$_data['type'] = 1;
				$allot->insert($_data);

				set_price_log($v['uid'],$type,$my_fee,'对冲','下线客户平仓对冲',$order_id,$nowmoney);
			}

			$_fee = round($_fee*$v['rebate']/100,2);


		}

		//分佣金
		foreach ($myoids as $k => $v) {


			if($yj_fee <= 0){
				continue;
			}

			if($v['feerebate'] <= 0 || $v['feerebate'] > 100){
				continue;
			}

			//分给我的钱
			$my_fee = round($yj_fee*(100-$v['feerebate'])/100,2);

			if($my_fee <= 0.01){
				continue;
			}

			//余额
			$nowmoney = $userinfo->where('uid',$v['uid'])->value('usermoney');
			if($is_win == 1 || $is_win == 2){	//有效订单
				$ids = $userinfo->where('uid',$v['uid'])->setInc('usermoney', $my_fee);
				$type = 1;
			}else{
				$ids = null;
			}
			if($ids){
				$_data['is_win'] = $is_win;
				$_data['time'] = $nowtime;
				$_data['uid'] = $v['uid'];
				$_data['order_id'] = $order_id;
				$_data['my_fee'] = $my_fee;
				$_data['nowmoney'] = $nowmoney;
				$_data['type'] = 2;
				$allot->insert($_data);

				set_price_log($v['uid'],$type,$my_fee,'客户手续费','下线客户下单手续费',$order_id,$nowmoney);
			}

			$yj_fee = round($yj_fee*$v['feerebate']/100,2);


		}
		*/

	}



	/**
	 * 获取K线。缓存起来
	 * @author lukui  2017-08-13
	 * @return [type] [description]
	 */
	public function cachekline()
	{

		$pro = db('productinfo')->field('pid')->where('isdelete',0)->select();
		$kline = cache('cache_kline');
		foreach ($pro as $k => $v) {

			$res[$v['pid']][1] = $this->getkdata($v['pid'],60,1,1);
			if(!$res[$v['pid']][1]) $res[$v['pid']][1] = $kline[$v['pid']][1] ;
			$res[$v['pid']][5] = $this->getkdata($v['pid'],60,5,1);
			if(!$res[$v['pid']][5]) $res[$v['pid']][5] = $kline[$v['pid']][5] ;
			$res[$v['pid']][15] = $this->getkdata($v['pid'],60,15,1);
			if(!$res[$v['pid']][15]) $res[$v['pid']][15] = $kline[$v['pid']][15] ;
			$res[$v['pid']][30] = $this->getkdata($v['pid'],60,30,1);
			if(!$res[$v['pid']][30]) $res[$v['pid']][30] = $kline[$v['pid']][30] ;
			$res[$v['pid']][60] = $this->getkdata($v['pid'],60,60,1);
			if(!$res[$v['pid']][60]) $res[$v['pid']][60] = $kline[$v['pid']][60] ;
			$res[$v['pid']]['d'] = $this->getkdata($v['pid'],60,'d',1);
			if(!$res[$v['pid']]['d']) $res[$v['pid']]['d'] = $kline[$v['pid']]['d'] ;
		}



		cache('cache_kline',$res);

	}

	function getkline(){

		$kline = cache('cache_kline');
		$pid = input('pid');
		$interval = input('interval');

		if(!$interval || !$pid){
			return false;
		}

		$info = json_decode($kline[$pid][$interval],1);

		return exit(json_encode($info));;

	}



	public function post_curl($url,$data){
	    
	     
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
		curl_setopt($ch, CURLOPT_POSTFIELDS,$data);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER,true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		$result = curl_exec($ch);
		if (curl_errno($ch)) {
			print curl_error($ch);
		}
		curl_close($ch);
		return $result;
	}




}


 ?>
