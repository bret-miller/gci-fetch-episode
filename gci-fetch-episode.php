<?php
/*
Plugin Name:       GCI Media Fetch & Render Content
Plugin URI:        https://github.com/bret-miller/gci-fetch-episode
Description:       Fetch audio/video/podcast episode and channel information; render video player content
Version:           1.2.8.2
Tested up to:      6.4.-
Author:            Bret Miller, Grace Communion International
GitHub Plugin URI: bret-miller/gci-fetch-episode
*/

define('gci-fetch-epiosde-version', '1.2.8.2');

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
		//print_r($post);
		if ($post->error) {
			$retobj=['success'=>0,'error'=>$post->error];
			$post=false;
		}
		if ($post) {
			$retobj=$gf->get_video_array($post);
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
			$cachekey = 'gci-fetch-episodie-'.$site.'-'.$id;
			$retobj = wp_cache_get($cachekey,'gci-fetch-episode');
			if (!$retobj) {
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
				//$retobj['url']=$url;
				//$retobj['curlcode']=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
				//$retobj['curlerrn']=curl_errno($ch);
				//$retobj['curlerrm']=curl_error($ch);
				curl_close($ch);
				wp_cache_set($cachekey,$retobj,'',86400);
			}
		}
		return (array)$retobj;
	}

	// ================================================================================
	// Get a post object from id whether published or not
	function get_post($id) {
		$cachekey = 'gci-fetch-episode-post-'.$id;
		$post = wp_cache_get($cachekey,'');
		if (!$post) {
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
			wp_cache_set($cachekey,$post,'',86400);
		}
		return $post;
	}
	
	// ================================================================================
	// Get video array
	function get_video_array($post) {
		if ($post) {
			$fileid=get_field('video_id',$post);
			$retobj=[
				'success' => '1',
				'id' => $post->ID,
				'url' => get_the_permalink($post),
				'title' => $post->post_title,
				'fileCat' => $this->get_video_catabbr($fileid),
				'fileID' => $fileid,
				'youtubeID' => get_field('youtube_id',$post),
				'isTooOld' => false,
				'isVideo' => get_field('video',$post),
				'isAudio' => get_field('audio',$post),
				'widescreen' => get_field('widescreen',$post),
				'mp3Link' => get_field('mp3_link',$post),
				'mp4Link' => get_field('mp4_link',$post),
				'mp4LoRes' => get_field('mp4_lores_link',$post),
				'mp4EngSub' => get_field('mp4_eng_subtitles',$post),
				'wmvVodLink' => get_field('wmv_vodcast_link',$post),
				'wmvHRLink' => get_field('wmv_hi_res_link',$post),
				'isoLink' => get_field('iso_dvd_image_link',$post),
				'intro' => get_field('intro',$post),
				'teaser' => get_field('teaser',$post),
				'videoimg' => false,
				'content' => get_field('content',$post),
				'transcript' => apply_filters( 'the_content', get_the_content(false,false,$post)),
				];
			if ($retobj['youtubeID']){
				$retobj['downloadYouTube']='https://www.youtube.com/watch?v=' . $retobj['youtubeID'];
			} else {
				$retobj['downloadYouTube'] = '';
			}

			$videoimg = get_field('image',$post);
			if ($videoimg) {
				$retobj['videoimg'] = $videoimg['url'];
			} else {
				$apikey = 'AIzaSyB_q8gwjfsaup8O5dHQYJK4aNhtctHqZxw'; // YouTube Data API authorization key.
				$vidimg = false;
				$vidjson= false;
				$vidinfo= false;
				$vidthumbs = false;
				if ($retobj['youtubeID']) {
					// Use YouTube Data API to get the video snippet.
					$vidjson = file_get_contents('https://www.googleapis.com/youtube/v3/videos?part=snippet&id='.$retobj['youtubeID'].'&key='.$apikey);
					if ($vidjson) {
						$vidinfo = json_decode($vidjson,true);
						if (array_key_exists('items',$vidinfo)) {
							$vitems = $vidinfo['items'];
							if ($vitems) {
								if (array_key_exists('0',$vitems)) {
									$vitem = $vitems[0];
									if ($vitem) {
										if (array_key_exists('snippet',$vitem)) {
											$vsnip = $vitem['snippet'];
											if (array_key_exists('thumbnails',$vsnip)) {
												$vidthumbs = $vsnip['thumbnails'];
												if ($vidthumbs) {
													if (array_key_exists('maxres',$vidthumbs)) {
														$vidimg = $vidthumbs['maxres']['url'];
													} else if (array_key_exists('high',$vidthumbs)) {
														$vidimg = $vidthumbs['high']['url'];
													} else if (array_key_exists('default',$vidthumbs)) {
														$vidimg = $vidthumbs['default']['url'];
													}
												}
											}
										}
									}
								}
							}
						}
					}
					

		/* Debug code
		$f = fopen("/home/gciwww/logs/! gci-fetch-episode.log", "a");
        fwrite($f,"\n--------------------------------------------------------------------------------\n");
		fwrite($f,"vidinfo:\n".print_r($vidinfo,true)."\n\n");
		fwrite($f,"vitems:\n".print_r($vitems,true)."\n\n");
		fwrite($f,"vitem:\n".print_r($vitem,true)."\n\n");
		fwrite($f,"vsnip:\n".print_r($vsnip,true)."\n\n");
		fwrite($f,"vidthumbs:\n".print_r($vidthumbs,true)."\n");
        fwrite($f,"--------------------------------------------------------------------------------\n");
        fclose($f);
		// */
					if (!$vidimg) {
						// Fallback to the YouTube Embed API if no snippet.
						$vidjson = file_get_contents('https://www.youtube.com/oembed?url=http://www.youtube.com/watch?v='.$retobj['youtubeID'].'&format=json');
						if ($vidembj) {
							$videmb = json_decode($vidembj,true);
							$vidimg = $videmb['thumbnail_url'];
						} else {
							// Fallback to manual URL building.
							$vidimg='https://img.youtube.com/vi/'.$retobj['youtubeID'].'/maxresdefault.jpg';
							if (!file_get_contents($vidimg)) {
								$vidimg='https://i.ytimg.com/vi/'.$retobj['youtubeID'].'/hqdefault.jpg';
							}
						}
					}
				}
				if ($vidimg) {
					$retobj['videoimg'] = $vidimg;
				}
			}
			$cats = get_the_terms($post,'media-categories');
			$c = 0;
			if (is_array($cats)) {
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
			} else {
						$retobj['catslug']='';
						$retobj['catname']='';
						$retobj['rssurl'] = '';
						$retobj['appleurl'] = '';
						$retobj['playurl'] = '';
						$retobj['googleurl'] = '';
						$retobj['spotify'] = '';
						$retobj['sticher'] = '';
						$retobj['podaddict'] = '';
			}
		} else {
			$retobj=[
				'success'=>'0',
				'error'=>'Missing post parameter.'
				];
		}

		return $retobj;
	}
	
	// ================================================================================
	// Get folder for video category from file ID
	function get_video_catabbr($videoID) {
		if ($this->starts_with($videoID, 'SpOL')){
			$catAbrv = 'SpOL';		
		} else if ($this->starts_with($videoID, 'RSB')) {
			$catAbrv = 'RSB';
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


// ================================================================================
// Class to contain GCI video rendering functions 

class GCIVideo {
	public GCIFetchEpisode $ep;
	public $vp;
	public $vid;
	private $playerww;
	private $playerhh;
	private $invidblock;
	private $vidid;
	public $xtratext;

	function __construct() {
		global $gcivideo_id;
		if (!$gcivideo_id) {
			$gcivideo_id=1;
		} else {
			$gcivideo_id+=1;
		}
		$this->ep = new GCIFetchEpisode();
		$this->vp = false;
		$this->vid = [];
		$this->playerww=972;
		$this->playerhh=547;
		$this->invidblock = false;
		$this->vidid = $gcivideo_id;
		$this->xtratext = '';
		wp_enqueue_script('jquery-ui-core','',array('jquery'));
		wp_enqueue_script('jquery-ui-dialog','',array('jquery-ui-core'));
		wp_enqueue_style('jquery-ui-smoothness','https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/themes/smoothness/jquery-ui.min.css');
		wp_enqueue_script( 'wp-mediaelement',NULL,NULL,NULL,true );
		wp_enqueue_style( 'wp-mediaelement' );
		wp_enqueue_style('gci-mediaelement',plugin_dir_url( __FILE__ ).'style.css',array('wp-mediaelement'),constant('gci-fetch-epiosde-version'));
		wp_enqueue_script('gci-video-handlers',plugin_dir_url( __FILE__ ).'js/gci-video-handlers.js',array('jquery'),constant('gci-fetch-epiosde-version'),true);
	}
	
	// Load video array from post ID or WP_POST object
	function load_video($postOrId) {
		if (gettype($postOrId)=='integer') {
			$this->vp = $this->ep->get_post($postOrId);
		} else {
			$this->vp = $postOrId;
		}
		if ($this->vp) {
			$this->vid = $this->ep->get_video_array($this->vp);
			if ($this->vid['success'] == 0) {
				$this->vid=[];
			}
		} else {
			$this->vid=[];
		}
	}
	
	// Fetch video array from another site
	function fetch_video($site,$id) {
		$this->vid = $this->ep->fetch_remote_episode($site,$id);
		if ($this->vid['success'] == 0) {
			$this->vid=[];
		}
	}
	
	// Set player size, default is 972 x 547
	function player_size($ww,$hh) {
		$this->playerww=$ww;
		$this->playerhh=$hh;
	}
	
	// Build rendered video block from list of parts:
	// titleh1,titleh2,intro,player,playlink,xtratext,links,teaser,textlink,content,printtranscript,modaltranscript
	function get_rendered_video_block(string $partlist="titleh1,intro,player,links,teaser,content,printtranscript,modaltranscript") {
		/* Debug code
		echo "\n\n<!-- ====================================================================================================\n";
		echo "Part list: $partlist\n";
		echo "Video array:\n";
		print_r($this->vid);
		echo "\n ==================================================================================================== -->\n";
		// */
		$rend = "\n"; //start with newline
		$myparts = explode(",",$partlist);
		foreach ($myparts as $part) {
			if ($part=="titleh1") {
				$rend .= $this->end_video_block();
				if ($this->vid['title']) {
					$rend .= '<div class="vidtitle"><h1>'.$this->vid['title']."</h1></div>\n";
				}
			} elseif ($part=="titleh2") {
				$rend .= $this->end_video_block();
				if ($this->vid['title']) {
					$rend .= '<div class="vidtitle"><h2>'.$this->vid['title']."</h2></div>\n";
				}
			} elseif ($part=="intro") {
				$rend .= $this->end_video_block();
				if ($this->vid['intro']) {
					$rend .= '<div class="video content teaser intro">'."\n";
					$rend .= $this->vid['intro']."\n";
					$rend .= "</div><!-- end .video.content.teaser.intro -->\n";
				}
			} elseif (($part=="player")||($part=='playlink')) {
				if (!$this->invidblock) {
					$rend .= '<div class="media-content" id="gcivideo_'.$this->vidid.'">';
					$this->invidblock = true;
				}
				$rend .= '<div class="video-embed">';
				if ($this->vid['isVideo']) {
					if ($this->vid['youtubeID']) {
						if ($part=='playlink') {
							$rend.='<div class="vidlink"><p>Watch video on YouTube: <a href="'.$this->vid['downloadYouTube'].'">'.$this->vid['downloadYouTube']."</a></p></div>\n";
						} elseif (wp_is_mobile()) {
							$_SERVER['COMET_CACHE_ALLOWED'] = FALSE; // Don't cache mobile pages
							$rend .= '<div class="vidframe"><iframe width="'.$this->playerww.'" height="'.$this->playerhh.'" src="https://www.youtube.com/embed/' . $this->vid['youtubeID'] . '?autoplay=0&rel=0" frameborder="0" allowfullscreen></iframe></div>'."\n";
						} else {
							$rend .= '<div class="vidframe"><video id="gcivplayer_'.$this->vidid.'" width="'.$this->playerww.'" height="'.$this->playerhh.'" controls="controls" preload="none" data-mejsoptions=\'{"youtube":{"rel":0,"autoplay":0}}\' >'."\n".'<source type="video/youtube" src="https://www.youtube.com/watch?v=' . $this->vid['youtubeID'] . '" />'."\n".'</video></div>'."\n";
						}
					} else {
						$videoToPlay = $this->selectFile($this->vid['fileCat'] . '/' . $this->vid['fileID']);
						if ($videoToPlay){
							if (str_ends_with($videoToPlay,'.flv')) {
								$this->vid['isTooOld'] = true;
								$rend .= "<p>Video is too old to play online. Consider listening to the audio, or downloading and playing with VLC Media Player.</p>"."\n";
							} elseif ($part=='playlink') {
								$rend .= '<div class="vidlink"><p>Watch video: <a href="https://cloud.gci.org/dl/'.$videoToPlay.'">https://cloud.gci.org/dl/'.$videoToPlay."</a></p></div>\n";
							} else {
								$videoShortcode = '[video src="https://cloud.gci.org/dl/player/' . $videoToPlay . '" autoplay=0 width='.$this->playerww.' height='.$this->playerhh.']';
								$rend .= '<div class="vidframe">';
								$rend .= do_shortcode($videoShortcode);
								$rend .= "</div>\n";
							}
						} else {
							$rend .= "<p>Video unavailable (no file to play).</p>"."\n";
						}
					}
				} else {
					//$rend .= "<p>Video unavailable (video not checked).</p>"."\n";
				}
				$rend .= "</div><!-- .video-embed -->\n";
				if ($this->vid['isAudio']) {
					$videoToPlay = $this->vid['fileCat'] . '/' . $this->vid['fileID'] . '.mp3';
					if ($part=='playlink') {
						//$videoToPlay = 'https://cloud.gci.org/dl/' . $videoToPlay . '.mp3';
						$rend .= '<div class="vidlink"><p>Listen to audio: <a href="https://cloud.gci.org/dl/'.$videoToPlay.'">https://cloud.gci.org/dl/'.$videoToPlay."</a></p></div>\n";
					} else {
						$rend .= '<div class="audio-embed">'."\n";
						//$audioShortcode = '[audio src="https://cloud.gci.org/dl/player/' . $videoToPlay .'" autoplay=0]';
						//$rend .= "<!-- audioShortcode: ".$audioShortcode." -->\n";
						//$rend .= do_shortcode($audioShortcode)."\n";
						$rend .= '<audio class="mejs__player" preload="none" style="width: 100%;" controls="controls">'."\n";
						$rend .= '<source type="audio/mpeg" src="https://cloud.gci.org/dl/player/' . $videoToPlay . '">'."\n";
						$rend .= "</audio>\n";
						if ($this->vid['isTooOld']) {
							$rend .= "<p>Video is too old to play online. Consider listening to the audio, or downloading and playing with VLC Media Player.</p>\n";
						}
						$rend .= "</div><!-- .audio-embed -->\n";
					}
				}
			} elseif ($part=="xtratext") {
				$rend .= '<div class="video xtratext">'.$this->xtratext."</div>\n";
			} elseif ($part=="links") {
						$rend .= '<div class="video links">'."\n";
							if (($this->vid['isVideo']) && ($this->vid['isAudio'])&&(!$this->vid['isTooOld'])) { // watch & listen links only if there are both
								if (($this->vid['isVideo'])) {
									$rend .= '<div class="link watch"><a href="javascript:;">Watch</a></div>'."\n";
								}
								
								if ($this->vid['isAudio']) {
									$rend .= '<div class="link listen"><a href="javascript:;">Listen</a></div>'."\n";
								}
							}
							$downloadMP3File = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.mp3';
							$downloadMP4File = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.mp4';
							$downloadMP4LoRes= 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'-LR.mp4';
							$downloadMP4EngSub= 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'-ENGSUB.mp4';
							$vidSize = '-480';
							$vidSize2 = '-640';
							$w = '';
							if ($this->vid['widescreen']) {
								$vidSize = '-480W';
								$vidSize2 = '-854W';
								$w = 'W';
							}
							$downloadWMVFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].$vidSize.'.wmv';
							$downloadWMVHDFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].$vidSize2.'.wmv';
							$downloadISOFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.iso';
	
							if ($this->vid['isVideo'] || $this->vid['isAudio']) {
							if ($this->vid['mp3Link'] || $this->vid['mp4Link'] || $this->vid['mp4LoRes'] || $this->vid['mp4EngSub'] || $this->vid['wmvVodLink'] || $this->vid['wmvHRLink'] || $this->vid['isoLink'] || $this->vid['downloadYouTube']
								|| ($this->vid['rssurl']) || ($this->vid['appleurl']) || ($this->vid['googleurl']) || ($this->vid['spotify']) || ($this->vid['sticher']) || ($this->vid['podaddict']) ) {
								$rend .= '<div class="link options">Download/Subscribe<div></div>'."\n";
								$rend .= "<ul>\n";
									if ($this->vid['mp3Link']) {
										$rend .= '<li><div><a href="'.$downloadMP3File.'"><i class="fas fa-file-audio"></i></a> <a href="'.$downloadMP3File.'">Download Audio</a></div></li>'."\n";
									}
									if ($this->vid['mp4Link']) {
										$rend .= '<li><div><a href="'.$downloadMP4File.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4File.'">Download Video</a></div></li>'."\n";
									}
									if ($this->vid['mp4LoRes']) {
										$rend .= '<li><div><a href="'.$downloadMP4LoRes.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4LoRes.'">Low Res Video</a></div></li>'."\n";
									}
									if ($this->vid['mp4EngSub']) {
										$rend .= '<li><div><a href="'.$downloadMP4EngSub.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4EngSub.'">Video with English Subtitles</a></div></li>'."\n";
									}
									if ($this->vid['wmvVodLink']) {
										$rend .= '<li><a href="'.$downloadWMVFile.'">WMV - Vodcast</a></li>'."\n";
									}
									if ($this->vid['wmvHRLink']) {
										$rend .= '<li><a href="'.$downloadWMVHDFile.'">WMV - High Resolution</a></li>'."\n";
									}
									if ($this->vid['isoLink']) {
										$rend .= '<li><a href="'.$downloadISOFile.'">ISO - DVD Image</a></li>'."\n";
									}
									if ($this->vid['videoimg']) {
										$rend .= '<li><div><a href="'.$this->vid['videoimg'].'"><i class="fas fa-file-image"></i></a> <a href="'.$this->vid['videoimg'].'">Thumbnail</a></div></li>'."\n";
									}
									if ($this->vid['downloadYouTube']) {
										$rend .= '<li><div><a href="'.$this->vid['downloadYouTube'].'" target="_blank"><i class="fab fa-youtube-square"></i></a> <a href="'.$this->vid['downloadYouTube'].'" target="_blank">Watch on YouTube</a></div></li>'."\n";
									}
									if ($this->vid['rssurl']) {
										$rend .= '<li><div><a href="'.$this->vid['rssurl'].'"><i class="fas fa-rss"></i></a> ';
										$rend .= '<a href="'.$this->vid['rssurl'].'">RSS Feed</a></div></li>'."\n";
									}
									if ($this->vid['appleurl']) {
										$rend .= '<li><div><a href="'.$this->vid['appleurl'].'"><i class="fas fa-podcast"></i></a> ';
										$rend .= '<a href="'.$this->vid['appleurl'].'">Apple Podcast</a></div></li>'."\n";
									}
								/*	if ($this->vid['playurl']) {
										$rend .= '<li><div><a href="'.$this->vid['playurl'].'"><img src="'.$this->getImageUri('google-play.png').'" style="width:15px;height:15px;" alt="Google Podcast link"></a>';
										$rend .= '<a href="'.$this->vid['playurl'].'">Google Play</a></div></li>'."\n";
									}
								*/	if ($this->vid['googleurl']) {
										$rend .= '<li><div><a href="'.$this->vid['googleurl'].'"><img src="'.$this->getImageUri('google-podcast.png').'" style="width:15px;height:15px;" alt="Google Podcast link"></a>';
										$rend .= '<a href="'.$this->vid['googleurl'].'">Google Podcast</a></div></li>'."\n";
									}
									if ($this->vid['spotify']) {
										$rend .= '<li><div><a href="'.$this->vid['spotify'].'"><img src="'.$this->getImageUri('spotify.png').'" style="width:15px;height:15px;" alt="Spotify link"></a>';
										$rend .= '<a href="'.$this->vid['spotify'].'">Spotify</a></div></li>'."\n";
									}
									if ($this->vid['sticher']) {
										$rend .= '<li><div><a href="'.$this->vid['sticher'].'"><img src="'.$this->getImageUri('stitcher.png').'" style="width:15px;height:15px;" alt="Stitcher link"></a>';
										$rend .= '<a href="'.$this->vid['sticher'].'">Stitcher</a></div></li>'."\n";
									}
									if ($this->vid['podaddict']) {
										$rend .= '<li><div><a href="'.$this->vid['podaddict'].'"><img src="'.$this->getImageUri('podcast-addict.webp').'" style="width:15px;height:15px;" alt="Spotify link"></a>';
										$rend .= '<a href="'.$this->vid['podaddict'].'">Podcast Addict</a></div></li>'."\n";
									}
								$rend .= '</ul>'."\n";
								$rend .= '</div><!-- .link.options -->'."\n";
							}
							}
							if ($this->vid['transcript']) {
								$rend .= '<div class="link transcript">Program Transcript +</div>'."\n";
							}
						$rend .= "</div><!-- .links -->\n";
			} elseif ($part=="teaser") {
				$rend .= $this->end_video_block();
				if ($this->vid['teaser']) {
					$rend .= '<div class="video content teaser">'."\n";
					$rend .= $this->vid['teaser']."\n";
					$rend .= "</div><!-- end .video.content.teaser -->\n";
				}
			} elseif ($part=="content") {
				$rend .= $this->end_video_block();
				if ($this->vid['content']) {
					$rend .= '<div class="video content">'."\n";
					$rend .= $this->vid['content']."\n";
					$rend .= "</div><!-- end .video.content -->\n";
				}
			} elseif ($part=="textlink") {
				$rend .= $this->end_video_block();
				$rend.='<div class="video textlink"><p>';
				if ($this->vid['downloadYouTube']) {
					$rend.='Watch video on YouTube: <a href="'.$this->vid['downloadYouTube'].'">'.$this->vid['downloadYouTube'].'</a>';
				} elseif ($this->vid['isVideo']) {
					$videoToPlay = $this->selectFile($this->vid['fileCat'] . '/' . $this->vid['fileID']);
					$rend.='Watch video: <a href="https://cloud.gci.org/dl/player/'.$videoToPlay.'">https://cloud.gci.org/dl/player/'.$videoToPlay.'</a>';
				} elseif ($this->vid['isAudio']) {
					$videoToPlay = $this->vid['fileCat'] . '/' . $this->vid['fileID'] . '.mp3';
					$rend.='Listen to audio: <a href="https://cloud.gci.org/dl/'.$videoToPlay.'">https://cloud.gci.org/dl/'.$videoToPlay.'</a>';
				}
				$rend.="</p></div>\n";
			} elseif ($part=="printtranscript") {
				$rend .= $this->end_video_block();
				if ($this->vid['transcript']) {
					$rend .= '<div class="printonly video transcript">'."\n";
					$rend .= '<div class="inner">'."\n";
					$rend .= '<div class="pad">'."\n";
					$rend .= '<header><h1>Program Transcript</h1><hr /></header>'."\n";
					$rend .= '<div class="content">'.$this->vid['transcript'].'</div><!--end .content-->'."\n";
					$rend .= '</div><!--end .pad-->'."\n";
					$rend .= '</div><!--end .inner-->'."\n";
					$rend .= '</div><!--end .printonly.transcript-->'."\n";
				}
			} elseif ($part=="modaltranscript") {
				$rend .= $this->end_video_block();
				if ($this->vid['transcript']) {
					$rend .= '<div class="modal video transcript gcivideo_'.$this->vidid.'">'."\n";
					$rend .= '<div class="inner">'."\n";
					$rend .= '<div class="pad">'."\n";
					$rend .= '<div class="close-btn trans"></div>'."\n";
					$rend .= '<header><h1>Program Transcript</h1><hr /></header>'."\n";
					$rend .= '<div class="content">'.$this->vid['transcript'].'</div><!--end .content-->'."\n";
					$rend .= '</div><!--end .pad-->'."\n";
					$rend .= '</div><!--end .inner-->'."\n";
					$rend .= '</div><!--end .modal.video.transcript-->'."\n";
				}
			} 
		}
		$rend .= "\n";
		return $rend;
	}
	
	// End the video block (next section is not in the block)
	function end_video_block() {
		$rend = "";
		if ($this->invidblock) {
			$rend = "</div><!-- .video-content -->\n";
			$this->invidblock = false;
		}
		return $rend;
	}
	
	// Build rendered video list item (used in category pages)
	function get_rendered_list_item($opts=['episode'=>1]) {
		$rend = "\n".'<div class="gcividlistitem" data-vid="'.$this->vidid.'"><div>'."\n";; 
		if ($this->vid['videoimg']) {
			$rend .= '    <div class="image" style="background-image:url(\''.$this->vid['videoimg'].'\')"> </div>'."\n";
		} else if ($this->vid['youtubeID']) {
			$vidjson = file_get_contents('https://www.youtube.com/oembed?url=http://www.youtube.com/watch?v='.$this->vid['youtubeID'].'&format=json');
			if ($vidjson) {
				$vidinfo = json_decode($vidjson,true);
				$vidimg = $vidinfo['thumbnail_url'];
			} else {
				$vidimg='https://img.youtube.com/vi/'.$this->vid['youtubeID'].'/maxresdefault.jpg';
			}
			
			$rend .= '    <div class="image" style="background-image:url(\''.$vidimg.'\')"> </div>'."\n";
		}
		if ($this->vid['title']) {
			$rend .= '    <h2>'.$this->vid['title']."</h2>\n";
		}
		if ($this->vid['teaser']) {
			$myteaser = $this->vid['teaser'];
		} elseif ($this->vid['intro']) {
			$myteaser = $this->vid['intro'];
		} elseif ($this->vid['content']) {
			$myteaser = $this->vid['content'];
		} else {
			$myteaser = $this->vid['transcript'];
		}
		if ($myteaser) {
			$rend .= '    <div class="teaser">'."\n";
			$rend .= $this->html_cut($myteaser,250)."\n";
			$rend .= "</div><!-- end .teaser -->\n";
		}
		$rend .= "</div>\n";
		$rend .= '<div class="vlist-act">'."\n";
		if ($this->vid['isVideo']) {
			if ($this->vid['youtubeID']) {
				$videoToPlay = $this->vid['youtubeID'];
			} else {
				$videoToPlay = 'https://cloud.gci.org/dl/player/' . $this->vid['fileCat'] . '/' . $this->vid['fileID'] . '.mp4';
			}
			$rend .= '    <span class="btn small"><a href="javascript:" onclick="gciVidPlay(\''.$this->vidid.'\',\''.$videoToPlay.'\');" title="Watch video"><i class="fas fa-video"></i><span> Watch</span></a></span>'."\n";
		}
		if ($this->vid['isAudio']) {
			$audioToPlay = 'https://cloud.gci.org/dl/player/' . $this->vid['fileCat'] . '/' . $this->vid['fileID'] . '.mp3';
			$rend .= '    <span class="btn small"><a href="javascript:" onclick="gciAudPlay(\''.$this->vidid.'\',\''.$audioToPlay.'\');" title="Listen to audio"><i class="fas fa-headphones"></i><span> Listen</span></a></span>'."\n";
		}
		if ($this->vid['transcript']) {
			$rend .= '    <span class="btn small"><a href="javascript:" onclick="gciVidRead(\''.$this->vidid.'\');" title="Read Transcript"><i class="fas fa-file-alt"></i><span> Read</span></a></span>'."\n";
		}
		if (($opts['episode'])&&($this->vid['url'])) {
			$rend .= '    <span class="btn small"><a href="'.$this->vid['url'].'" title="Go to episode page"><i class="fas fa-link"></i><span> Episode</span></a></span>'."\n";
		}
		if ($this->vid['mp3Link'] || $this->vid['mp4Link'] || $this->vid['mp4LoRes'] || $this->vid['mp4EngSub'] || $this->vid['wmvVodLink'] || $this->vid['wmvHRLink'] || $this->vid['isoLink'] || $this->vid['downloadYouTube']) {
			$rend .= '    <span class="btn small download"><a href="javascript:" title="Download options" class="vlistdl" onclick="gciVidToggleDownload(\''.$this->vidid.'\')"><i class="fas fa-file-arrow-down"></i><span> Download</span></a>'."\n";
			$downloadMP3File = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.mp3';
			$downloadMP4File = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.mp4';
			$downloadMP4LoRes= 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'-LR.mp4';
			$downloadMP4EngSub= 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'-ENGSUB.mp4';
			$vidSize = '-480';
			$vidSize2 = '-640';
			$w = '';
			if ($this->vid['widescreen']) {
				$vidSize = '-480W';
				$vidSize2 = '-854W';
				$w = 'W';
			}
			$downloadWMVFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].$vidSize.'.wmv';
			$downloadWMVHDFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].$vidSize2.'.wmv';
			$downloadISOFile = 'https://cloud.gci.org/dl/'.$this->vid['fileCat'].'/'.$this->vid['fileID'].'.iso';
	
			$rend .= '<ul id="gcivl-download-'.$this->vidid.'">'."\n";
				if ($this->vid['mp3Link']) {
					$rend .= '<li><div><a href="'.$downloadMP3File.'"><i class="fas fa-file-audio"></i></a> <a href="'.$downloadMP3File.'">Download Audio</a></div></li>'."\n";
				}
				if ($this->vid['mp4Link']) {
					$rend .= '<li><div><a href="'.$downloadMP4File.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4File.'">Download Video</a></div></li>'."\n";
				}
				if ($this->vid['mp4LoRes']) {
					$rend .= '<li><div><a href="'.$downloadMP4LoRes.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4LoRes.'">Low Res Video</a></div></li>'."\n";
				}
				if ($this->vid['mp4EngSub']) {
					$rend .= '<li><div><a href="'.$downloadMP4EngSub.'"><i class="fas fa-file-video"></i></a> <a href="'.$downloadMP4EngSub.'">Video with English Subtitles</a></div></li>'."\n";
				}
				if ($this->vid['wmvVodLink']) {
					$rend .= '<li><a href="'.$downloadWMVFile.'">WMV - Vodcast</a></li>'."\n";
				}
				if ($this->vid['wmvHRLink']) {
					$rend .= '<li><a href="'.$downloadWMVHDFile.'">WMV - High Resolution</a></li>'."\n";
				}
				if ($this->vid['isoLink']) {
					$rend .= '<li><a href="'.$downloadISOFile.'">ISO - DVD Image</a></li>'."\n";
				}
				if ($this->vid['videoimg']) {
					$rend .= '<li><div><a href="'.$this->vid['videoimg'].'"><i class="fas fa-file-image"></i></a> <a href="'.$this->vid['videoimg'].'">Thumbnail</a></div></li>'."\n";
				}
				if ($this->vid['downloadYouTube']) {
					$rend .= '<li><div><a href="'.$this->vid['downloadYouTube'].'" target="_blank"><i class="fab fa-youtube-square"></i></a> <a href="'.$this->vid['downloadYouTube'].'" target="_blank">Watch on YouTube</a></div></li>'."\n";
				}
				if ($this->vid['rssurl']) {
					$rend .= '<li><div><a href="'.$this->vid['rssurl'].'"><i class="fas fa-rss"></i></a> ';
					$rend .= '<a href="'.$this->vid['rssurl'].'">RSS Feed</a></div></li>'."\n";
				}
				if ($this->vid['appleurl']) {
					$rend .= '<li><div><a href="'.$appleurl.'"><i class="fas fa-podcast"></i></a> ';
					$rend .= '<a href="'.$appleurl.'">Apple Podcast</a></div></li>'."\n";
				}
				if ($this->vid['googleurl']) {
					$rend .= '<li><div><a href="'.$this->vid['googleurl'].'"><img src="'.$this->getImageUri('google-podcast.png').'" style="width:15px;height:15px;" alt="Google Podcast link"></a>';
					$rend .= '<a href="'.$this->vid['googleurl'].'">Google Podcast</a></div></li>'."\n";
				}
				if ($this->vid['spotify']) {
					$rend .= '<li><div><a href="'.$this->vid['spotify'].'"><img src="'.$this->getImageUri('spotify.png').'" style="width:15px;height:15px;" alt="Spotify link"></a>';
					$rend .= '<a href="'.$this->vid['spotify'].'">Spotify</a></div></li>'."\n";
				}
				if ($this->vid['sticher']) {
					$rend .= '<li><div><a href="'.$this->vid['sticher'].'"><img src="'.$this->getImageUri('stitcher.png').'" style="width:15px;height:15px;" alt="Stitcher link"></a>';
					$rend .= '<a href="'.$this->vid['sticher'].'">Stitcher</a></div></li>'."\n";
				}
				if ($this->vid['podaddict']) {
					$rend .= '<li><div><a href="'.$this->vid['podaddict'].'"><img src="'.$this->getImageUri('podcast-addict.webp').'" style="width:15px;height:15px;" alt="Spotify link"></a>';
					$rend .= '<a href="'.$this->vid['podaddict'].'">Podcast Addict</a></div></li>'."\n";
				}
			$rend .= '</ul></span>'."\n";
		}

		$rend .= "</div><!-- end .vlist-act -->\n";
		$rend .= "</div><!-- end .gcividlistitem -->\n";
		if ($this->vid['isAudio']) {
			$rend .= '<div id="gcivl-aplayer-'.$this->vidid.'" class="gcivlaplayer"><div class="player"></div></div>'."\n";
		}
		if ($this->vid['transcript']) {
			$rend .= '<div id="gcivl-transcript-'.$this->vidid.'" class="hidden">'.$this->vid['transcript']."\n</div><!-- end #gcivl-transcript -->\n";
		}
		$rend .= "\n";
		return $rend;
	}
	
	function end_video_list() {
		return '<div class="gcivl-end-list"></div>'."\n";
	}
	
	function getPopupDialogs() {
		$rend  = "\n".'<div class="gcivl-vplayer"><div class="player"></div></div>'."\n";
		$rend .= '<div class="modal video transcript gcivl-transcript">'."\n";
		$rend .= '<div class="inner">'."\n";
		$rend .= '<div class="pad">'."\n";
		$rend .= '<div class="close-btn trans"></div>'."\n";
		$rend .= '<header><h1>Program Transcript</h1><hr /></header>'."\n";
		$rend .= '<div class="content"></div><!--end .content-->'."\n";
		$rend .= '</div><!--end .pad-->'."\n";
		$rend .= '</div><!--end .inner-->'."\n";
		$rend .= '</div><!--end .modal.video.transcript-->'."\n";
		return $rend;
	}

	// Get the file URL for the player
	function selectFile($program) {
		$file = FALSE;
		$url = esc_url('https://cloud.gci.org/_lib/GetProgramFileInfo.php?program='.$program);
		$body = file_get_contents($url);
		if ($body) {
			$pinfo=(array)json_decode($body);
			if (array_key_exists('file',$pinfo)) {
				$file=$pinfo['file'];
			}
		}
		return $file;
	}

	// Get the URI for an image
	function getImageUri($image) {
		$uri = plugin_dir_url( __FILE__ )."images/".$image;
		return $uri;
	}

	// Trim text on word boundary
	function html_cut($intext, $max_length) {
		$tags   = array();
		$result = "";

		$is_open   = false;
		$grab_open = false;
		$is_close  = false;
		$in_double_quotes = false;
		$in_single_quotes = false;
		$tag = "";

		$i = 0;
		$stripped = 0;
		$text = strip_tags($intext,['a','br','p','span']);
		$stripped_text = strip_tags($text);

		while ($i < strlen($text) && $stripped < strlen($stripped_text) && $stripped < $max_length) {
			$symbol  = $text[$i];
			$result .= $symbol;

			switch ($symbol) {
			   case '<':
					$is_open   = true;
					$grab_open = true;
					break;

			   case '"':
				   if ($in_double_quotes)
					   $in_double_quotes = false;
				   else
					   $in_double_quotes = true;
					break;

				case "'":
				  if ($in_single_quotes)
					  $in_single_quotes = false;
				  else
					  $in_single_quotes = true;
					break;

				case '/':
					if ($is_open && !$in_double_quotes && !$in_single_quotes) {
						$is_close  = true;
						$is_open   = false;
						$grab_open = false;
					}
					break;

				case ' ':
					if ($is_open)
						$grab_open = false;
					else
						$stripped++;
					break;

				case '>':
					if ($is_open) {
						$is_open   = false;
						$grab_open = false;
						array_push($tags, $tag);
						$tag = "";
					}
					else if ($is_close) {
						$is_close = false;
						array_pop($tags);
						$tag = "";
					}
					break;

				default:
					if ($grab_open || $is_close)
						$tag .= $symbol;
					if (!$is_open && !$is_close)
						$stripped++;
			}
			$i++;
		}
		if ($stripped >= $max_length) {
			$result = $result . '...';
		}
		while ($tags)
			$result .= "</".array_pop($tags).">";

		return $result;
	}

}


// ================================================================================
// Shortcode to insert video item in page.
add_action('init','gci_fetch_episode_init_shortcodes');
function gci_fetch_episode_init_shortcodes() {
	add_shortcode('gcivideo','gci_fetch_episode_gcivideo_shortcode');
}
function gci_fetch_episode_gcivideo_shortcode($atts) {
	global $gcivideo_shortcode_dialog_rendered;
	$attr = shortcode_atts(['id' => 'invalid', 'site' => 'this', 'episode' => 'on'], $atts);
	$siteid = $attr['site'];
	$sitelist = ['this', 'gci', 'resources', 'archive', 'equipper', 'update'];
	$rval = '*** Invalid site parameter ***';
	if (strlen($siteid) > 9) {
		$siteid = 'invalid';
	} else if (!in_array($siteid,$sitelist)) {
		$siteid = 'invalid';
	}
	if (($siteid != 'invalid') && (array_key_exists('id', $attr))) {
		$rval = '*** Invalid video id specified ***';
		$vidid = $attr['id'];
		$rval .= '<br />id is present in array, value is '.$vidid;
		if (is_numeric($vidid)) {
			$rval .= '<br />id is numeric';
			$vidid = intval($vidid);
			$gv = new GCIVideo();
			if ($siteid == 'this') {
				$gv->load_video($vidid);
			} else {
				$gv->fetch_video($siteid, $vidid);
			}
			$opts = ['episode' => 1];
			$attr['episode'] = strtolower($attr['episode']);
			if (in_array($attr['episode'],['0','false','off','no'])) {
				$opts['episode'] = 0;
			}
			$rval = $gv->get_rendered_list_item($opts);
			if (!$gcivideo_shortcode_dialog_rendered) {
				$gcivideo_shortcode_dialog_rendered = 1;
				$rval .= "\n" . $gv->getPopupDialogs();
			}
		}
	}
	return $rval;
}
?>