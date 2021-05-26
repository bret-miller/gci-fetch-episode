<?php
/*
Plugin Name:       GCI Fetch Episode
Plugin URI:        https://github.com/bret-miller/gci-fetch-episode
Description:       Fetch audio/video/podcast episode and channel information
Version:           0.3.2
Tested up to:      5.7.2
Author:            Bret Miller, Grace Communion International
GitHub Plugin URI: bret-miller/gci-fetch-episode
*/

// ================================================================================
// Add post ID to edit page
add_action('edit_form_before_permalink','gci_fetch_postid');
function gci_fetch_postid($post) {
	$html="\t".'<div class="inside">'."\n";
	$html.="\t\t".'<div style="padding:10px 10px 0;"><strong>Post ID: </strong>'.$post->ID."</div>\n";
	$html.="\t</div>\n";
	echo $html;
}

// ================================================================================
// AJAX Handler: Return JSON object of a local video/audio/podcast episode

add_action('wp_ajax_fetchlocalepisode', 'gci_fetch_local_episode');
add_action('wp_ajax_nopriv_fetchlocalepisode', 'gci_fetch_local_episode');
function gci_fetch_local_episode() {
	$gf = new GCIFetchEpisode();
	header('Content-Type: text/json');
	$id=false;
	if (array_key_exists('id',$_REQUEST)) {
		$id=$_REQUEST['id'];
	}
	if ($id) {
		//$post = get_post($id);
		$post = $gf->get_post($id);
		if ($post->error) {
			$retobj=['success'=>0,'error'=>$post-error];
			$post=false;
		}
		if ($post) {
			$fileid=get_field('video_id',$post);
			$retobj=[
				'success'=>'1',
				'id'=>$post->ID,
				'url'=>get_the_permalink($post),
				'title'=>$post->post_title,
				'fileCat'=>$gf->get_video_catabbr($fileid),
				'fileID'=>$fileid,
				'youtubeID'=>get_field('youtube_id',$post),
				'mp3Link'=>get_field('mp3_link',$post),
				'mp4Link'=>get_field('mp4_link',$post),
				'teaser'=>get_field('teaser',$post),
				'content'=>get_field('content',$post),
				'transcript'=>$post->post_content,
				];
			$cats = get_the_terms($post,'media-categories');
			$c = 0;
			foreach ( $cats as $cat ) {
				$c++;
				if ($c == 1) {
					$retobj['catslug']=$cat->slug;
					$retobj['catname']=$cat->name;
					$retobj['rssurl'] = get_field('feedburner_url',$cat);
					$retobj['appleurl'] = get_field('apple_podcast_url',$cat);
					$retobj['playurl'] = get_field('google_play_url',$cat);
					$retobj['googleurl'] = get_field('google_podcast_url',$cat);
					$retobj['spotify'] = get_field('spotify_url',$cat);
					$retobj['sticher'] = get_field('stitcher_url',$cat);
					$retobj['podaddict'] = get_field('podcast_addict_url',$cat);
				}
			}
		} elseif (!$retobj) {
			$retobj=[
				'success'=>'0',
				'error'=>'Post '.$id.' not found.'
				];
		}
	} else {
		$retobj=[
			'success'=>'0',
			'error'=>'Missing "id" parameter.'
			];
	}
	echo json_encode($retobj);
	wp_die();
}

// ================================================================================
// AJAX Handler: Return JSON object of a remote video/audio/podcast episode

add_action('wp_ajax_fetchremoteepisode', 'gci_fetch_remote_episode');
add_action('wp_ajax_nopriv_fetchremoteepisode', 'gci_fetch_remote_episode');
function gci_fetch_remote_episode() {
	header('Content-Type: text/json');
	$retobj=false;
	$site=false;
	if (array_key_exists('site',$_REQUEST)) {
		$site=$_REQUEST['site'];
	} else {
		$retobj=[
			'success'=>'0',
			'error'=>'Missing "site" parameter.'
			];

	}
	$id=false;
	if (array_key_exists('id',$_REQUEST)) {
		$id=$_REQUEST['id'];
	} else {
		$retobj=[
			'success'=>'0',
			'error'=>'Missing "id" parameter.'
			];
	}
	if (!$retobj) {
		$gcifetch = new GCIFetchEpisode();
		$retobj = $gcifetch->fetch_remote_episode($site,$id);
	}
	echo json_encode($retobj);
	wp_die();
}

// ================================================================================
// Class to contain GCI fetch functions 

class GCIFetchEpisode {	

	function __construct() {
		// anything on init goes here
	}
	
	// ================================================================================
	// Return JSON object of a remote video/audio/podcast episode
	function fetch_remote_episode($site,$id) {
		$sitearr=[
			'gci'=>'https://www.gci.org',
			'resources'=>'https://resources.gci.org',
			'archive'=>'https://archive.gci.org',
			'equipper'=>'https://equipper.gci.org',
			'update'=>'https://update.gci.org',
			];
		if (!$site) {
			$siteurl=false;
			$retobj=[
				'success'=>'0',
				'error'=>'Missing "site" parameter.',
			];
		} elseif (array_key_exists($site,$sitearr)) {
			$siteurl=$sitearr[$site];
		} else {
			$siteurl=false;
			$retobj=[
				'success'=>'0',
				'error'=>'Site '.$site.' is not a valid site.',
			];
		}
		if (!$id) {
			$retobj=[
				'success'=>'0',
				'error'=>'Missing "id" parameter.'
				];
		} elseif ($siteurl) {
			$url = $siteurl.'/wp-admin/admin-ajax.php?action=fetchlocalepisode&id='.$id;
			//echo $url."\n";
			$ch = curl_init();
			curl_setopt($ch,CURLOPT_RETURNTRANSFER,1); // return as string content
			curl_setopt($ch,CURLOPT_CONNECTTIMEOUT,5); // 5 second retry
			curl_setopt($ch,CURLOPT_PORT, 443); // always https
			curl_setopt($ch,CURLOPT_SSL_VERIFYPEER,0); // don't worry about the certificate validity
			curl_setopt($ch,CURLOPT_SSL_VERIFYHOST,2); // but make sure the host name matches
			curl_setopt($ch,CURLOPT_URL,$url);
			$retobj = json_decode(curl_exec($ch));
			//echo 'Response code '.curl_getinfo($ch,CURLINFO_RESPONSE_CODE)."\n";
			//echo 'Error: '.curl_errno($ch)."\n";
			//echo curl_error($ch)."\n";
			curl_close($ch);
		}
		return (array)$retobj;
	}

	// ================================================================================
	// Get a post object from id whether published or not
	function get_post($id) {
		$qp = [
			'post_status'=>array('publish','future','pending','draft'),
			'posts_per_page'=>1,
			'post_type'=>'any',
			'p'=>$id
		];
		$wq = new WP_Query($qp);
		//print_r($wq->query_vars);
		if ($wq->found_posts > 0) {
			$post = $wq->posts[0];
		} else {
			$post = new stdclass();
			$post->error = print_r($wq->query,true);
		}
		return $post;
	}
	
	// ================================================================================
	// Get folder for video category from file ID
	function get_video_catabbr($videoID) {
		if ($this->starts_with($videoID, 'SpOL')){
			$catAbrv = 'SpOL';		
		} else if ($this->starts_with($videoID, 'YI')) {
			$catAbrv = 'YI';
		} else if ($this->starts_with($videoID, 'DIM')) {
			$catAbrv = 'DIM';
		} else if ($this->starts_with($videoID, 'WFO')) {
			$catAbrv = 'PastorVid';
		} else if ($this->starts_with($videoID, 'REALTeams')) {
			$catAbrv = 'REALTeams';
		} else if ($this->starts_with($videoID, 'GCPod')) {
			$catAbrv = 'GCPod';
		} else if ($this->starts_with($videoID, 'GR')) {
			$catAbrv = 'GReverb';
		} else if (strpos($videoID, 'CHacks') === 0) {
			$catAbrv = 'CHacks';
		} else {
			$catAbrv = 'MiscVid';
		}
		return $catAbrv;
	}

	// ================================================================================
	// Test if text starts with string
	function starts_with($string,$start) {
		$regex='/^'.$start.'/i';
		return preg_match($regex,$string);
	}

}
?>