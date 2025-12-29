import cv2
import numpy as np
import os
import shutil
import tempfile
import argparse
import json
import time
import re
import csv
import pandas as pd
from pathlib import Path
from PIL import Image
import torch
from tqdm import tqdm
from transformers import AutoProcessor, Qwen2VLForConditionalGeneration
import zipfile
from textblob import TextBlob
import spacy
from sentence_transformers import SentenceTransformer, util
from fuzzywuzzy import fuzz
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.linear_model import LogisticRegression
import concurrent.futures
 
# Configure module-level logging for consistent error handling
import logging
logging.basicConfig(level=logging.INFO, format='%(asctime)s %(levelname)s: %(message)s')
logger = logging.getLogger(__name__)

# Simple in-memory model cache to avoid reloading heavy models repeatedly
_MODEL_CACHE = {}


def load_model(model_name, device=None):
    """Load a model (and processor when applicable) for the given name and device.

    Returns a dict with at least the key 'model'. For multi-modal Qwen models
    the dict will also include 'processor' and 'type' == 'qwen'. For sentence
    transformer models the dict will include 'type' == 'sentence' and 'model'.
    """
    device = device or ("cuda" if torch.cuda.is_available() else "cpu")
    display_device = device
    if device == "cuda" and not torch.cuda.is_available():
        logger.warning("CUDA requested but not available. Fallback to CPU.")
        device = "cpu"
        display_device = "cpu"

    # -- Try loading Qwen (Vision-Language) --
    if "Qwen" in model_name:
        try:
            logger.info(f"Loading Qwen model {model_name} on {display_device}...")
            
            # Helper to load processor
            def get_processor():
                min_pixels = 256 * 28 * 28
                max_pixels = 448 * 28 * 28
                return AutoProcessor.from_pretrained(
                    model_name,
                    min_pixels=min_pixels,
                    max_pixels=max_pixels
                )

            # Try loading with quantization if on CUDA
            if device == "cuda":
                try:
                    from transformers import BitsAndBytesConfig
                    bnb_config = BitsAndBytesConfig(
                        load_in_4bit=True,
                        bnb_4bit_compute_dtype=torch.float16,
                        bnb_4bit_use_double_quant=True,
                    )
                    model = Qwen2VLForConditionalGeneration.from_pretrained(
                        model_name,
                        quantization_config=bnb_config,
                        torch_dtype=torch.float16,
                        device_map="auto",
                    )
                    logger.info("Loaded Qwen with 4-bit quantization.")
                    return {'type': 'qwen', 'model': model, 'processor': get_processor()}
                except Exception as e:
                    logger.warning(f"Failed to load quantized Qwen (likely missing bitsandbytes/CUDA): {e}. Trying standard load...")

            # Standard load (CPU or CUDA without quantization)
            # For CPU, use float32 to be safe, or bfloat16 if supported.
            dtype = torch.float32 if device == "cpu" else torch.float16
            
            # Create offload directory
            offload_dir = os.path.join(os.getcwd(), "model_offload")
            os.makedirs(offload_dir, exist_ok=True)
            
            model = Qwen2VLForConditionalGeneration.from_pretrained(
                model_name,
                torch_dtype=dtype,
                device_map="auto", # Use accelerate for offloading
                offload_folder=offload_dir,
                offload_state_dict=True,
                low_cpu_mem_usage=True
            )
            logger.info(f"Loaded Qwen (standard) on {device} with disk offloading.")
            return {'type': 'qwen', 'model': model, 'processor': get_processor()}
            
        except Exception as e:
            logger.error(f"Failed to load Qwen model {model_name}: {e}")
            raise # Don't fallback to SentenceTransformer for Qwen!

    # -- SBERT / Other models --
    try:
        logger.info(f"Loading sentence transformer {model_name} on {device}...")
        st = SentenceTransformer(model_name, device=device)
        return {'type': 'sentence', 'model': st}
    except Exception as e:
        logger.exception(f"Error loading model {model_name}: {e}")
        raise


def get_cached_model(model_name, device=None):
    # Normalize device when None to avoid inconsistent cache keys
    if device is None:
        device = "cuda" if torch.cuda.is_available() else "cpu"
    key = f"{model_name}_{device}"
    if key not in _MODEL_CACHE:
        _MODEL_CACHE[key] = load_model(model_name, device)
    return _MODEL_CACHE[key]


class MemoryAwareProcessor:
    """Utility to split image lists into GPU-memory-safe chunks.

    It estimates per-image GPU usage (after resizing to model resolution)
    and chooses a batch size that fits within the configured `max_gpu_mb`.
    """
    def __init__(self, max_gpu_mb=4000, bytes_per_element=2, overhead_multiplier=3.0):
        # bytes_per_element: 2 for float16, 4 for float32
        self.max_gpu_memory = int(max_gpu_mb * 1024 * 1024)
        self.bytes_per_element = bytes_per_element
        self.overhead_multiplier = overhead_multiplier

    def _estimate_image_gpu_usage(self, pil_image, model_resolution=(448, 448)):
        # Estimate memory in bytes for one image tensor after resizing
        try:
            w, h = model_resolution
        except Exception:
            w, h = 448, 448

        # 3 channels (RGB) * width * height * bytes per element
        base = 3 * w * h * self.bytes_per_element
        # account for activations/overhead
        est = int(base * self.overhead_multiplier)
        return max(est, 1024 * 1024)  # at least 1MB

    def _calculate_optimal_batch_size(self, images, model_resolution=(448, 448)):
        if not images:
            return 1

        # Use first valid image as representative
        rep = None
        for im in images:
            if im is not None:
                rep = im
                break
        if rep is None:
            return 1

        per_image = self._estimate_image_gpu_usage(rep, model_resolution=model_resolution)
        if per_image <= 0:
            return 1

        batch = max(1, int(self.max_gpu_memory / per_image))
        return min(batch, len(images))

    def process_in_chunks(self, images, process_fn, model_resolution=(448, 448)):
        """Split `images` into optimal chunks and call `process_fn(chunk)` for each.

        `process_fn` should accept a list of PIL images and return a list of results
        in the same order. Returns concatenated results.
        """
        results = []
        if not images:
            return results

        batch_size = self._calculate_optimal_batch_size(images, model_resolution=model_resolution)

        for i in range(0, len(images), batch_size):
            chunk = images[i:i+batch_size]
            try:
                chunk_res = process_fn(chunk)
            except Exception as e:
                logger.warning(f"Chunk processing failed: {e} — falling back to per-image processing")
                chunk_res = []
                for im in chunk:
                    try:
                        chunk_res.append(process_fn([im])[0])
                    except Exception:
                        chunk_res.append("")

            results.extend(chunk_res)

            # clear CUDA cache between chunks when possible
            try:
                if torch.cuda.is_available():
                    torch.cuda.empty_cache()
            except Exception:
                pass

        return results

# ============================================================
# 1. IMAGE PREPROCESSING SYSTEM (ExamAnswerPreprocessor)
# ============================================================

class ExamAnswerPreprocessor:
    def __init__(self, debug_visuals=False):
        # Dynamic parameters that will be calculated based on image size
        self.min_box_area = None
        self.max_box_area = None
        self.aspect_ratio_range = (1.0, 10.0)
        self.debug_visuals = debug_visuals

    def _calculate_dynamic_thresholds(self, image_shape):
        """Calculate dynamic thresholds based on image size."""
        h, w = image_shape[:2]
        total_area = h * w
        
        # Dynamic area thresholds based on image size
        self.min_box_area = int(total_area * 0.005)  # 0.5% of total area
        self.max_box_area = int(total_area * 0.3)    # 30% of total area
        
        # Dynamic morphological kernel sizes
        self.horizontal_kernel_length = max(30, int(w * 0.1))
        self.vertical_kernel_length = max(30, int(h * 0.1))
        
        logger.debug(f"Dynamic thresholds - Min area: {self.min_box_area}, Max area: {self.max_box_area}")

    def enhance_contrast(self, image):
        """Enhance contrast using CLAHE on L channel."""
        try:
            lab = cv2.cvtColor(image, cv2.COLOR_BGR2LAB)
            l, a, b = cv2.split(lab)
            clahe = cv2.createCLAHE(clipLimit=3.0, tileGridSize=(8, 8))
            l_enh = clahe.apply(l)
            lab_enh = cv2.merge([l_enh, a, b])
            return cv2.cvtColor(lab_enh, cv2.COLOR_LAB2BGR)
        except Exception:
            return image

    def reduce_noise(self, image):
        return cv2.GaussianBlur(image, (3, 3), 0)

    def adaptive_threshold(self, image):
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        try:
            binary = cv2.adaptiveThreshold(gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                           cv2.THRESH_BINARY, 15, 9)
        except Exception:
            _, binary = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        return binary

    def remove_borders(self, image):
        """Crop outer dark borders if present."""
        if len(image.shape) == 3:
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        else:
            gray = image.copy()
        _, thresh = cv2.threshold(gray, 10, 255, cv2.THRESH_BINARY)
        contours, _ = cv2.findContours(thresh, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        if not contours:
            return image
        largest = max(contours, key=cv2.contourArea)
        x, y, w, h = cv2.boundingRect(largest)
        return image[y:y+h, x:x+w]

    def remove_borders_fast(self, gray_image):
        """Fast border removal working on a grayscale image.

        Designed to be lightweight and fast for batch preprocessing.
        """
        try:
            if len(gray_image.shape) == 3:
                gray = cv2.cvtColor(gray_image, cv2.COLOR_BGR2GRAY)
            else:
                gray = gray_image

            _, thresh = cv2.threshold(gray, 10, 255, cv2.THRESH_BINARY)
            contours, _ = cv2.findContours(thresh, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
            if not contours:
                return gray
            largest = max(contours, key=cv2.contourArea)
            x, y, w, h = cv2.boundingRect(largest)
            return gray[y:y+h, x:x+w]
        except Exception:
            return gray_image

    def fast_preprocess(self, image):
        """Combine common preprocessing steps in a single fast pass.

        Returns a binary image suitable for contour/text region detection.
        """
        # Convert to grayscale (single-pass)
        if len(image.shape) == 3:
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        else:
            gray = image.copy()

        # Fast border crop on grayscale
        gray = self.remove_borders_fast(gray)

        # Small blur to reduce noise
        gray = cv2.GaussianBlur(gray, (3, 3), 0)

        # Adaptive threshold — tuned for typical exam scans
        binary = cv2.adaptiveThreshold(gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                       cv2.THRESH_BINARY, 11, 2)
        return binary

    def _detect_via_lines(self, image_gray, vis):
        """Detect boxes via horizontal/vertical line detection with dynamic parameters."""
        h, w = image_gray.shape
        
        # Calculate dynamic thresholds if not set
        if self.min_box_area is None:
            self._calculate_dynamic_thresholds(image_gray.shape)
        
        # Use adaptive threshold
        binary = cv2.adaptiveThreshold(image_gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                      cv2.THRESH_BINARY, 11, 7)
        binary_inv = cv2.bitwise_not(binary)
        
        # Remove outer border with dynamic border percentage
        border_percent = 0.02  # Reduced for better edge detection
        border_pixels = int(min(w, h) * border_percent)
        mask = np.zeros_like(binary_inv)
        mask[border_pixels:h-border_pixels, border_pixels:w-border_pixels] = 255
        binary_masked = cv2.bitwise_and(binary_inv, mask)
        
        # Dynamic kernel sizes based on image dimensions
        horizontal_kernel = cv2.getStructuringElement(cv2.MORPH_RECT, 
                                                     (self.horizontal_kernel_length, 1))
        vertical_kernel = cv2.getStructuringElement(cv2.MORPH_RECT, 
                                                   (1, self.vertical_kernel_length))
        
        # Detect horizontal and vertical lines
        horizontal_lines = cv2.morphologyEx(binary_masked, cv2.MORPH_OPEN, horizontal_kernel)
        vertical_lines = cv2.morphologyEx(binary_masked, cv2.MORPH_OPEN, vertical_kernel)
        
        # Combine and close gaps
        box_lines = cv2.bitwise_or(horizontal_lines, vertical_lines)
        kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (5, 5))
        closed = cv2.morphologyEx(box_lines, cv2.MORPH_CLOSE, kernel, iterations=2)
        
        contours, _ = cv2.findContours(closed, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        
        candidates = []
        for cnt in contours:
            x, y, ww, hh = cv2.boundingRect(cnt)
            area = cv2.contourArea(cnt)
            aspect_ratio = max(ww, hh) / min(ww, hh) if min(ww, hh) > 0 else 0
            
            # Dynamic filtering based on calculated thresholds
            if (area > self.min_box_area and area < self.max_box_area and 
                ww > w * 0.8 and hh > h * 0.4 and  # Dynamic min dimensions
                ww < w * 0.8 and hh < h * 0.4 and    # Dynamic max dimensions
                self.aspect_ratio_range[0] <= aspect_ratio <= self.aspect_ratio_range[1]):
                
                candidates.append(cnt)
                if self.debug_visuals:
                    cv2.rectangle(vis, (x, y), (x+ww, y+hh), (255, 0, 0), 2)  # Blue for line detection
        
        return candidates

    def _detect_via_text_regions(self, image_gray, vis):
        """Detect answer areas via text/handwriting regions with dynamic parameters."""
        h, w = image_gray.shape
        
        # Calculate dynamic thresholds if not set
        if self.min_box_area is None:
            self._calculate_dynamic_thresholds(image_gray.shape)
        
        # Use different threshold to capture handwriting
        _, binary = cv2.threshold(image_gray, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        binary_inv = cv2.bitwise_not(binary)
        
        # Apply morphological operations to connect text regions
        kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (3, 3))
        dilated = cv2.morphologyEx(binary_inv, cv2.MORPH_DILATE, kernel, iterations=2)
        
        # Find connected components (text regions)
        n_labels, labels, stats, centroids = cv2.connectedComponentsWithStats(dilated, connectivity=8)
        
        candidates = []
        for i in range(1, n_labels):  # Skip background
            x, y, ww, hh, area = stats[i]
            
            # Dynamic filtering for text regions
            min_text_area = self.min_box_area * 0.5
            max_text_area = self.max_box_area * 0.2
            
            if (area > min_text_area and area < max_text_area and 
                hh > h * 0.05 and hh < h * 0.5 and 
                ww > w * 0.5 and ww < w * 0.7):
                
                # Dynamic expansion based on region size
                expand_x = max(10, int(ww * 0.1))
                expand_y = max(5, int(hh * 0.1))
                x = max(0, x - expand_x)
                y = max(0, y - expand_y)
                ww = min(w - x, ww + 2 * expand_x)
                hh = min(h - y, hh + 2 * expand_y)
                
                contour = np.array([[[x, y]], [[x+ww, y]], [[x+ww, y+hh]], [[x, y+hh]]])
                candidates.append(contour)
                if self.debug_visuals:
                    cv2.rectangle(vis, (x, y), (x+ww, y+hh), (0, 255, 255), 2)  # Yellow for text detection
        
        return candidates

    def _detect_via_contours(self, image_gray, vis):
        """Direct contour detection with dynamic filtering."""
        h, w = image_gray.shape
        
        # Calculate dynamic thresholds if not set
        if self.min_box_area is None:
            self._calculate_dynamic_thresholds(image_gray.shape)
        
        # Use adaptive threshold for better contour detection
        binary = cv2.adaptiveThreshold(image_gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                      cv2.THRESH_BINARY, 11, 2)
        binary_inv = cv2.bitwise_not(binary)
        
        # Find contours
        contours, _ = cv2.findContours(binary_inv, cv2.RETR_LIST, cv2.CHAIN_APPROX_SIMPLE)
        
        candidates = []
        for cnt in contours:
            # Approximate contour to reduce noise
            epsilon = 0.02 * cv2.arcLength(cnt, True)
            approx = cv2.approxPolyDP(cnt, epsilon, True)
            
            x, y, ww, hh = cv2.boundingRect(approx)
            area = cv2.contourArea(approx)
            aspect_ratio = max(ww, hh) / min(ww, hh) if min(ww, hh) > 0 else 0
            
            # Dynamic filtering for rectangular regions
            if (len(approx) >= 4 and 
                area > self.min_box_area and area < self.max_box_area and
                ww > w * 0.6 and hh > h * 0.08 and
                ww < w * 0.9 and hh < h * 0.5 and
                self.aspect_ratio_range[0] <= aspect_ratio <= self.aspect_ratio_range[1]):
                
                candidates.append(approx)
                if self.debug_visuals:
                    cv2.rectangle(vis, (x, y), (x+ww, y+hh), (0, 0, 255), 2)  # Red for contour detection
        
        return candidates

    def _remove_overlapping_boxes(self, contours, overlap_threshold=0.6):
        """Remove duplicate/overlapping boxes with improved logic."""
        if not contours:
            return []
        
        # Convert to bounding rectangles
        boxes = [cv2.boundingRect(c) for c in contours]
        
        # Sort by area (largest first)
        areas = [w * h for (x, y, w, h) in boxes]
        indices = np.argsort(areas)[::-1]
        
        keep = []
        used = [False] * len(boxes)
        
        for i in indices:
            if used[i]:
                continue
                
            keep.append(contours[i])
            used[i] = True
            
            # Mark overlapping boxes as used
            x1, y1, w1, h1 = boxes[i]
            area1 = w1 * h1
            
            for j in range(len(boxes)):
                if used[j]:
                    continue
                    
                x2, y2, w2, h2 = boxes[j]
                
                # Calculate intersection
                xi = max(x1, x2)
                yi = max(y1, y2)
                wi = max(0, min(x1+w1, x2+w2) - xi)
                hi = max(0, min(y1+h1, y2+h2) - yi)
                intersection = wi * hi
                
                # Calculate union
                area2 = w2 * h2
                union = area1 + area2 - intersection
                
                # If overlap is significant, mark as used
                if union > 0 and intersection / union > overlap_threshold:
                    used[j] = True
        
        return keep

    def detect_drawn_squares(self, image_gray):
        """
        Comprehensive detection for exam answer boxes with multiple dynamic strategies.
        """
        vis = cv2.cvtColor(image_gray, cv2.COLOR_GRAY2BGR)
        h, w = image_gray.shape[:2]
        
        logger.debug(f"Image size: {w}x{h}")
        
        # Calculate dynamic thresholds
        self._calculate_dynamic_thresholds(image_gray.shape)
        
        # Strategy 1: Detect via line detection (for drawn boxes)
        candidates1 = self._detect_via_lines(image_gray, vis)
        
        # Strategy 2: Detect via text regions (for areas with handwritten answers)
        candidates2 = self._detect_via_text_regions(image_gray, vis)
        
        # Strategy 3: Direct contour detection
        candidates3 = self._detect_via_contours(image_gray, vis)
        
        # Combine all candidates and remove duplicates
        all_candidates = candidates1 + candidates2 + candidates3
        candidates = self._remove_overlapping_boxes(all_candidates)
        
        # Sort by vertical position
        candidates.sort(key=lambda cnt: cv2.boundingRect(cnt)[1])
        
        logger.debug(f"Final candidates: {len(candidates)}")
        
        # Visualize all final candidates
        for i, c in enumerate(candidates):
            x, y, ww, hh = cv2.boundingRect(c)
            cv2.rectangle(vis, (x, y), (x+ww, y+hh), (0, 255, 0), 3)
            cv2.putText(vis, f"Answer {i+1}", (x, y-10), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (255, 0, 0), 2)
        
        return candidates, vis

    def crop_inner_from_contour(self, gray, contour):
        """
        More generous cropping to avoid cutting off text.
        """
        x, y, w, h = cv2.boundingRect(contour)
        
        # Use much smaller border removal for answer boxes
        border_px = max(2, int(round(min(w, h) * 0.02)))
        
        inner_x = x + border_px
        inner_y = y + border_px
        inner_w = max(1, w - 2 * border_px)
        inner_h = max(1, h - 2 * border_px)
        
        return inner_x, inner_y, inner_w, inner_h

    def detect_and_crop_boxes(self, image):
        """
        Given a BGR image, detect boxes and return list of cropped inner images and a debug visual.
        """
        # 1. keep a copy for debug visualization
        original = image.copy()

        # 2. preprocess: enhance, denoise, grayscale
        enhanced = self.enhance_contrast(image)
        denoised = self.reduce_noise(enhanced)
        gray = cv2.cvtColor(denoised, cv2.COLOR_BGR2GRAY)

        # 3. Explicitly remove big outer border if present
        gray = cv2.cvtColor(self.remove_borders(cv2.cvtColor(gray, cv2.COLOR_GRAY2BGR)), cv2.COLOR_BGR2GRAY)

        # 4. detect candidate box contours
        candidates, vis = self.detect_drawn_squares(gray)

        cropped_results = []
        # For debug coloring
        debug_vis = cv2.cvtColor(gray, cv2.COLOR_GRAY2BGR)

        for idx, cnt in enumerate(candidates):
            # get inner crop coordinates from mask erosion
            ix, iy, iw, ih = self.crop_inner_from_contour(gray, cnt)

            # ensure coordinates inside image
            ix = max(0, ix); iy = max(0, iy)
            iw = min(iw, gray.shape[1] - ix); ih = min(ih, gray.shape[0] - iy)
            if iw <= 0 or ih <= 0:
                continue

            cropped = gray[iy:iy+ih, ix:ix+iw]

            # sometimes handwriting is light; apply simple adaptive threshold to crop for consistency
            try:
                cropped_bin = cv2.adaptiveThreshold(cropped, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                                    cv2.THRESH_BINARY, 15, 8)
            except Exception:
                _, cropped_bin = cv2.threshold(cropped, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)

            cropped_results.append(((cropped_bin, (ix, iy, iw, ih)), idx))

            # debug visuals: outer contour (green), inner crop box (blue)
            cv2.drawContours(debug_vis, [cnt], -1, (0, 255, 0), 2)
            cv2.rectangle(debug_vis, (ix, iy), (ix+iw, iy+ih), (255, 0, 0), 2)

        # sort cropped_results by y then x (top->bottom, left->right)
        cropped_results.sort(key=lambda item: (item[0][1][1], item[0][1][0]))  # sort by y, then x
        return [c for c in cropped_results], debug_vis

    def preprocess_image(self, image_path):
        image = cv2.imread(image_path)
        if image is None:
            raise ValueError(f"Could not read image: {image_path}")

        # Fast preprocessing: use a lightweight pipeline optimized for speed
        # Falls back to the more thorough pipeline if any step fails
        try:
            gray_fast = self.fast_preprocess(image)
            # detect candidates and crops using the fast binary image
            crops_with_idx, debug_vis = self.detect_drawn_squares(gray_fast)
            # convert returned contours into same structure as detect_and_crop_boxes
            # We need to build cropped_results similar to detect_and_crop_boxes
            cropped_results = []
            for idx, cnt in enumerate(crops_with_idx):
                ix, iy, iw, ih = self.crop_inner_from_contour(gray_fast, cnt)
                # ensure coordinates inside image
                ix = max(0, ix); iy = max(0, iy)
                iw = min(iw, gray_fast.shape[1] - ix); ih = min(ih, gray_fast.shape[0] - iy)
                if iw <= 0 or ih <= 0:
                    continue
                cropped = gray_fast[iy:iy+ih, ix:ix+iw]
                try:
                    cropped_bin = cv2.adaptiveThreshold(cropped, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                                                        cv2.THRESH_BINARY, 15, 8)
                except Exception:
                    _, cropped_bin = cv2.threshold(cropped, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
                cropped_results.append(((cropped_bin, (ix, iy, iw, ih)), idx))

            # sort cropped_results by y then x (top->bottom, left->right)
            cropped_results.sort(key=lambda item: (item[0][1][1], item[0][1][0]))
            crops_with_idx = cropped_results

        except Exception:
            # fallback: original thorough pipeline
            # detect and crop
            crops_with_idx, debug_vis = self.detect_and_crop_boxes(image)

        # convert to expected return format: list of (cropped_image, index)
        cropped_boxes = []
        for (cropped_bin, (ix, iy, iw, ih)), idx in crops_with_idx:
            cropped_boxes.append((cropped_bin, idx))

        # Save debug visual next to the source image if debug enabled
        if self.debug_visuals:
            debug_path = os.path.join(Path(image_path).parent, f"debug_{Path(image_path).stem}.png")
            cv2.imwrite(debug_path, debug_vis)

        # produce a full processed visual (binary of full page) for reference
        full_processed = cv2.cvtColor(self.adaptive_threshold(image), cv2.COLOR_GRAY2BGR)

        return cropped_boxes, full_processed

    def process_student_folder(self, student_folder, output_base_dir):
        student_id = os.path.basename(student_folder)
        output_student_dir = os.path.join(output_base_dir, student_id)
        os.makedirs(output_student_dir, exist_ok=True)
        processed_count = 0

        for image_file in sorted(os.listdir(student_folder)):
            if not image_file.lower().endswith(('.png', '.jpg', '.jpeg', '.tiff', '.bmp')):
                continue
            image_path = os.path.join(student_folder, image_file)
            try:
                cropped_boxes, full_processed = self.preprocess_image(image_path)
                # write each cropped box
                for box_img, box_num in cropped_boxes:
                    box_filename = f"{Path(image_file).stem}_answer_{box_num+1}.png"
                    box_path = os.path.join(output_student_dir, box_filename)
                    cv2.imwrite(box_path, box_img)
                    processed_count += 1

                # Save full processed
                full_filename = f"{Path(image_file).stem}_full_processed.png"
                full_path = os.path.join(output_student_dir, full_filename)
                cv2.imwrite(full_path, full_processed)

                logger.info(f"Processed {student_id}/{image_file}: found {len(cropped_boxes)} answer boxes")

            except Exception as e:
                logger.warning(f"Error processing {image_path}: {e}")
                continue

        return processed_count

# ============================================================
# 2. OCR SYSTEM (ExamOCREvaluator)
# ============================================================

class ExamOCREvaluator:
    def __init__(self, model_name="Qwen/Qwen2-VL-2B-Instruct", device=None, mode='balanced'):
        logger.info("Initializing Exam OCR Evaluation System...")
        self.model_name = model_name
        self.device = device or ("cuda" if torch.cuda.is_available() else "cpu")
        # Quality/Speed tradeoff modes: 'fast', 'balanced', 'accurate'
        self.mode = mode
        if mode == 'fast':
            self.max_new_tokens = 128
            self.model_resolution = (224, 224)
        elif mode == 'accurate':
            self.max_new_tokens = 512
            self.model_resolution = (672, 672)
        else:  # balanced
            self.max_new_tokens = 256
            self.model_resolution = (448, 448)

        # Use cached loader which handles Qwen multimodal and sentence-transformer types
        cached = get_cached_model(self.model_name, self.device)
        if cached.get('type') == 'qwen':
            self.model = cached.get('model')
            self.processor = cached.get('processor')
            logger.info(f"Quantized model and processor loaded from cache for {self.model_name}")
        else:
            # Fallback: if a sentence model was returned, assign model and set processor to None
            self.model = cached.get('model')
            self.processor = None
            logger.info(f"Loaded sentence model for {self.model_name} (processor not available)")

        # Prompt used for OCR extraction
        self.prompt = "Read and extract all handwritten or printed text from this exam image. Return the text only."

        # Memory-aware processor to split batches to fit GPU memory
        try:
            if torch.cuda.is_available():
                try:
                    total_mb = int(torch.cuda.get_device_properties(0).total_memory / (1024 * 1024))
                    # Use 60% of device memory as a safe default
                    guess_mb = max(1024, int(total_mb * 0.6))
                except Exception:
                    guess_mb = 4000
            else:
                guess_mb = 4000
        except Exception:
            guess_mb = 4000

        self.mem_processor = MemoryAwareProcessor(max_gpu_mb=guess_mb)

    def _prepare_inputs_for_generation(self, image):
        """Prepares model inputs efficiently (reusing the same prompt structure)."""
        # Resize image to model resolution according to selected mode
        try:
            img_resized = image.resize(self.model_resolution, Image.BICUBIC)
        except Exception:
            img_resized = image

        messages = [
            {
                "role": "user",
                "content": [{"type": "image", "image": img_resized}, {"type": "text", "text": self.prompt}]
            }
        ]
        text_with_placeholder = self.processor.apply_chat_template(messages, add_generation_prompt=True)
        inputs = self.processor(
            text=[text_with_placeholder],
            images=[img_resized],
            return_tensors="pt",
            padding=True
        )
        return {k: (v.to(self.device) if torch.is_tensor(v) else v) for k, v in inputs.items()}

    def _prepare_batch_inputs(self, images):
        """Prepare batched inputs for a list of PIL Image objects."""
        if not self.processor:
            raise RuntimeError("Processor not available for batched inputs")

        prompts = []
        resized_images = []
        for img in images:
            try:
                img_resized = img.resize(self.model_resolution, Image.BICUBIC)
            except Exception:
                img_resized = img
            messages = [{
                "role": "user",
                "content": [{"type": "image", "image": img_resized}, {"type": "text", "text": self.prompt}]
            }]
            prompts.append(self.processor.apply_chat_template(messages, add_generation_prompt=True))
            resized_images.append(img_resized)

        inputs = self.processor(
            text=prompts,
            images=resized_images,
            return_tensors="pt",
            padding=True
        )

        return {k: (v.to(self.device) if torch.is_tensor(v) else v) for k, v in inputs.items()}

    def extract_texts_from_images_batch(self, images, max_new_tokens=256):
        """Process multiple images at once and return list of cleaned texts."""
        # If processor not available (fallback model), process sequentially
        if not self.processor:
            results = []
            for img in images:
                results.append(self.extract_text_from_image(img, max_new_tokens=self.max_new_tokens))
            return results
        # Use memory-aware chunking to avoid OOM on GPU
        try:
            def process_chunk(chunk_imgs):
                inputs = self._prepare_batch_inputs(chunk_imgs)
                with torch.inference_mode():
                    output_ids = self.model.generate(**inputs, max_new_tokens=self.max_new_tokens)
                decoded = self.processor.batch_decode(output_ids, skip_special_tokens=True)
                return [self.clean_text(d.strip()) for d in decoded]

            texts = self.mem_processor.process_in_chunks(images, process_chunk, model_resolution=self.model_resolution)
            return texts
        except Exception as e:
            logger.exception(f"Batch extraction failed: {e}")
            # fallback to sequential
            results = []
            for img in images:
                results.append(self.extract_text_from_image(img, max_new_tokens=self.max_new_tokens))
            return results

    def clean_text(self, text: str) -> str:
        """Remove system/user/assistant remnants and clean punctuation."""
        if not text:
            return ""
        text = re.sub(r"You are a helpful.*?Return the text only\.?", "", text, flags=re.DOTALL | re.IGNORECASE)
        text = re.sub(r"(system|user|assistant)[:\s]*", "", text, flags=re.IGNORECASE)
        text = text.replace("..", ".").strip()
        text = re.sub(r"\n{2,}", "\n", text)
        return text.strip(" .\n\t")

    def extract_text_from_image(self, image, max_new_tokens=256):
        """Extract text with retry and dynamic token limit."""
        for attempt in range(2):
            try:
                inputs = self._prepare_inputs_for_generation(image)
                with torch.inference_mode():
                    output_ids = self.model.generate(**inputs, max_new_tokens=max_new_tokens)
                extracted_text = self.processor.batch_decode(output_ids, skip_special_tokens=True)[0].strip()
                cleaned = self.clean_text(extracted_text)

                # Retry with longer tokens if too short
                if len(cleaned.split()) < 5 and attempt == 0:
                    max_new_tokens = 512
                    continue
                return cleaned

            except ValueError as ve:
                msg = str(ve)
                if "Image features and image tokens do not match" in msg and attempt == 0:
                    logger.warning("Alignment issue while generating; retrying...")
                    time.sleep(0.1)
                    continue
                else:
                    logger.warning(f"ValueError during extract_text_from_image: {ve}")
                    return ""
            except Exception as e:
                logger.exception(f"Error extracting text: {e}")
                return ""
        return ""

    def evaluate_exam_folder(self, folder_path):
        results = []
        folder_path = Path(folder_path)
        subfolders = [f for f in folder_path.iterdir() if f.is_dir()]
        if not subfolders:
            logger.warning("No subfolders detected — treating all images as one student.")
            subfolders = [folder_path]

        for student_dir in tqdm(subfolders, desc="Processing students", mininterval=5):
            student_id = student_dir.name
            image_files = sorted(
                [f for f in student_dir.glob("*.jpg")] +
                [f for f in student_dir.glob("*.jpeg")] +
                [f for f in student_dir.glob("*.png")],
                key=lambda x: x.name
            )
            if not image_files:
                logger.warning(f"No images found in {student_dir}")
                continue

            # Stream images one-by-one (process in patches) with progress and ETA
            answers = {}
            total_images = len(image_files)
            start_time = time.time()
            with tqdm(total=total_images, desc=f"Processing {student_id}", unit="img") as pbar:
                for i, f in enumerate(image_files, start=1):
                    fname = f.name
                    try:
                        with Image.open(f) as img_obj:
                            img = img_obj.convert("RGB")
                            text = self.extract_text_from_image(img)
                    except Exception as e:
                        logger.warning(f"Skipping image {f}: {e}")
                        text = ""

                    answers[f"page_{i}"] = {
                        "image_file": fname,
                        "extracted_text": text
                    }

                    # Update progress bar and ETA
                    pbar.update(1)
                    elapsed = time.time() - start_time
                    if pbar.n > 0:
                        eta = elapsed / pbar.n * (total_images - pbar.n)
                    else:
                        eta = 0
                    pbar.set_postfix(ETA=f"{eta:.1f}s")

                    # Clear GPU cache periodically
                    if self.device == "cuda" and i % 5 == 0:
                        torch.cuda.empty_cache()

            results.append({
                "student_id": student_id,
                "answers": answers
            })

        return results

# ============================================================
# 3. NLP PROCESSING SYSTEM
# ============================================================

# NLP models will be loaded lazily when required to save memory and avoid unnecessary imports
nlp_en = None
nlp_ar = None


def get_nlp_model(lang='en'):
    """Lazily load and return a spaCy model for the requested language.

    Args:
        lang: 'en' or 'ar'
    Returns:
        Loaded spaCy language model or None if unavailable.
    """
    global nlp_en, nlp_ar

    if lang == 'en':
        if nlp_en is None:
            try:
                # disable parser/ner for a lightweight pipeline if not needed
                nlp_en = spacy.load("en_core_web_sm", disable=["parser", "ner"])
            except Exception:
                logger.info("English spaCy model not available")
                nlp_en = None
        return nlp_en

    elif lang == 'ar':
        if nlp_ar is None:
            try:
                nlp_ar = spacy.load("ar_core_web_sm", disable=["parser", "ner"])
            except Exception:
                logger.info("Arabic spaCy model not available")
                nlp_ar = None
        return nlp_ar

    else:
        return None

# Use cached sentence transformer
_sbert_entry = get_cached_model('paraphrase-multilingual-MiniLM-L12-v2', None)
sbert = _sbert_entry['model']

# Arabic preprocessing tools (optional)
try:
    from camel_tools.utils.dediac import dediac_ar
    HAVE_DEDIAC = True
except Exception:
    dediac_ar = lambda x: x
    HAVE_DEDIAC = False

# Minimal stopwords - keep most words for better matching
AR_STOPWORDS = {"من", "في", "على", "إلى", "عن", "مع", "و", "ف"}
EN_STOPWORDS = {"the", "a", "an", "is", "are", "was", "were", "of", "at", "by", "to", "from", "in", "on"}

# قاموس للكلمات الشائعة في الامتحانات العلمية
COMMON_SCIENCE_WORDS = {
    "heart": ["hert", "hart", "hartt", "herat"],
    "blood": ["blud", "blod", "bloud"],
    "pumps": ["pump", "pomps", "pumpes"],
    "body": ["bodey", "bodi", "bodie"],
    "oxygen": ["oxigen", "oxygin", "oxygn"],
    "breathe": ["breath", "breth", "breathh"],
    "water": ["watter", "wter", "watr"],
    "boiling": ["boilling", "boyling"],
    "degrees": ["degres", "degree"],
    "celsius": ["celcius", "celsious"],
    "gravity": ["graviti", "gravitty"],
    "pull": ["pul", "pulls"],
    "things": ["thing", "thinggs"],
    "photosynthesis": ["fotosynthesis", "photosintesis"],
    "plants": ["plant", "plantes"],
    "food": ["fod", "foood"],
    "sunlight": ["sun", "sunlite"],
    "process": ["proces", "prosess"]
}

def levenshtein_distance(s1, s2):
    """حساب مسافة Levenshtein بين كلمتين"""
    if len(s1) < len(s2):
        return levenshtein_distance(s2, s1)
    if len(s2) == 0:
        return len(s1)
    previous_row = range(len(s2) + 1)
    for i, c1 in enumerate(s1):
        current_row = [i + 1]
        for j, c2 in enumerate(s2):
            insertions = previous_row[j + 1] + 1
            deletions = current_row[j] + 1
            substitutions = previous_row[j] + (c1 != c2)
            current_row.append(min(insertions, deletions, substitutions))
        previous_row = current_row
    return previous_row[-1]

def correct_english_word(word):
    """تصحيح إملائي ذكي باستخدام قاموس مخصص + Levenshtein"""
    if len(word) < 2:
        return word
    original = word.lower()
    
    # البحث في القاموس المخصص أولاً
    best_match = original
    min_distance = 999
    for correct_word, common_mistakes in COMMON_SCIENCE_WORDS.items():
        # تحقق لو الكلمة مطابقة تماماً
        if original == correct_word:
            return correct_word
        
        # تحقق لو الكلمة في قائمة الأخطاء الشائعة
        if original in common_mistakes:
            return correct_word
        
        # حساب المسافة
        distance = levenshtein_distance(original, correct_word)
        # لو المسافة صغيرة (1-2 حرف فرق) واحتمال تكون الكلمة الصح
        if distance < min_distance and distance <= 2:
            min_distance = distance
            best_match = correct_word
    
    # لو لقينا match قريب في القاموس، استخدمه
    if min_distance <= 2:
        return best_match
    
    # لو مش في القاموس، استخدم TextBlob كـ fallback
    try:
        corrected = str(TextBlob(original).correct())
        if corrected and len(corrected) >= 2:
            distance = levenshtein_distance(original, corrected)
            if distance <= 2:
                return corrected
    except:
        pass
    
    return original

def normalize_arabic_word(word):
    """تطبيع عربي بسيط بدون تصحيح إملائي معقد"""
    w = word
    # إزالة التشكيل
    try:
        w = dediac_ar(w)
    except:
        pass
    # تطبيع الألف
    w = w.replace("إ", "ا").replace("أ", "ا").replace("آ", "ا")
    w = w.replace("ى", "ي")
    w = w.replace("ة", "ه")
    return w

def split_mixed_tokens(text):
    """فصل الكلمات العربية والإنجليزية"""
    tokens = re.findall(r"[\u0600-\u06FF]+|[A-Za-z]+(?:'[A-Za-z]+)?|\d+|[^\s\w]", str(text))
    result = []
    for t in tokens:
        if re.fullmatch(r"[\u0600-\u06FF]+", t):
            result.append((t, "ar"))
        elif re.fullmatch(r"[A-Za-z']+", t):
            result.append((t, "en"))
        else:
            result.append((t, "other"))
    return result

def clean_text_basic(text):
    """تنظيف أساسي للنص"""
    text = str(text)
    text = text.replace("\u2019", "'").replace("\u201c", '"').replace("\u201d", '"')
    text = re.sub(r"[^\s\u0600-\u06FFA-Za-z0-9°℃%.'،,،-]", " ", text)
    text = re.sub(r"\s+", " ", text).strip()
    return text

def normalize_mixed_text(text):
    """تطبيع نص مختلط مع تصحيح إملائي محسّن"""
    text = clean_text_basic(text)
    tokens = split_mixed_tokens(text)
    corrected_tokens = []
    
    for tok, lang in tokens:
        if lang == "ar":
            # تطبيع عربي
            w = normalize_arabic_word(tok)
            if w and len(w) >= 2 and w not in AR_STOPWORDS:
                corrected_tokens.append(w)
        elif lang == "en":
            # تصحيح إملائي إنجليزي
            w = correct_english_word(tok)
            if w and len(w) >= 2 and w.lower() not in EN_STOPWORDS:
                corrected_tokens.append(w)
        else:
            # أرقام ورموز
            if re.fullmatch(r"\d+|[°℃%]+", tok):
                corrected_tokens.append(tok)
    
    # دمج النتيجة
    normalized = " ".join(corrected_tokens).strip()
    normalized = re.sub(r"\s+", " ", normalized)
    return normalized

def evaluate_pair(original_answer, model_answer, model_emb=None):
    """تقييم الإجابة مع إظهار التصحيحات - نسخة محسّنة v2
    
    Args:
        original_answer: student's raw extracted text
        model_answer: model answer text (kept for reporting)
        model_emb: optional precomputed SBERT embedding for the model answer
    """
    norm_student = normalize_mixed_text(original_answer)
    norm_model = normalize_mixed_text(model_answer) if model_answer else ''
    
    if not norm_student or not norm_model:
        return {
            "original_answer": original_answer,
            "corrected_answer": norm_student,
            "model_answer": model_answer,
            "similarity": 0.0,
            "evaluation": "❌ Incorrect",
            "confidence": 0.0
        }
    
    # ============================================
    # 1. SBERT Semantic Similarity (50% - increased)
    # ============================================
    emb1 = sbert.encode(norm_student, convert_to_tensor=True)
    if model_emb is not None:
        emb2 = model_emb
    else:
        emb2 = sbert.encode(norm_model, convert_to_tensor=True)
    
    sbert_similarity = util.cos_sim(emb1, emb2).item()
    
    # ============================================
    # 2. Fuzzy Keyword Matching (20% - decreased, more lenient)
    # ============================================
    model_words = set(norm_model.lower().split())
    student_words = set(norm_student.lower().split())
    
    # Remove common stopwords
    stopwords = {'the', 'a', 'an', 'is', 'are', 'was', 'were', 'in', 'on', 'at', 'to', 'for', 'of', 'and', 'or', 
                 'في', 'من', 'إلى', 'على', 'عن', 'مع', 'هو', 'هي', 'أن', 'إن', 'ما', 'لا'}
    model_keywords = model_words - stopwords
    student_keywords = student_words - stopwords
    
    if model_keywords:
        # Exact match
        exact_matches = len(model_keywords & student_keywords)
        
        # Fuzzy match for remaining keywords
        fuzzy_matches = 0
        unmatched_model = model_keywords - student_keywords
        
        for model_kw in unmatched_model:
            for student_kw in student_keywords:
                similarity_ratio = fuzz.ratio(model_kw, student_kw)
                if similarity_ratio >= 85:  # 85% similarity threshold
                    fuzzy_matches += 0.8  # Partial credit for fuzzy match
                    break
                elif similarity_ratio >= 70:  # Lower threshold
                    fuzzy_matches += 0.5  # Lower partial credit
                    break
        
        keyword_match = (exact_matches + fuzzy_matches) / len(model_keywords)
    else:
        keyword_match = 0.0
    
    # ============================================
    # 3. Partial Credit Adjustment
    # ============================================
    # If SBERT is high but keywords low, boost keywords (correct meaning, different words)
    if sbert_similarity >= 0.7 and keyword_match < 0.5:
        keyword_match = min(keyword_match + 0.2, 1.0)
    
    # If keywords high but SBERT low, boost SBERT (has concepts but incomplete)
    if keyword_match >= 0.7 and sbert_similarity < 0.6:
        sbert_similarity = min(sbert_similarity + 0.15, 1.0)
    
    # ============================================
    # 4. Structure Similarity (20%)
    # ============================================
    student_sentences = len([s for s in norm_student.split('.') if s.strip()])
    model_sentences = len([s for s in norm_model.split('.') if s.strip()])
    
    if max(student_sentences, model_sentences) > 0:
        sentence_ratio = min(student_sentences, model_sentences) / max(student_sentences, model_sentences)
    else:
        sentence_ratio = 0.5
    
    student_points = norm_student.count('\n') + norm_student.count('-')
    model_points = norm_model.count('\n') + norm_model.count('-')
    
    if max(student_points, model_points) > 0:
        points_ratio = min(student_points, model_points) / max(student_points, model_points)
    else:
        points_ratio = 0.5
    
    structure_similarity = (sentence_ratio * 0.6 + points_ratio * 0.4)
    
    # ============================================
    # 5. Relaxed Length Penalty (10%)
    # ============================================
    student_len = len(norm_student)
    model_len = len(norm_model)
    
    if model_len > 0:
        length_ratio = student_len / model_len
        
        # More lenient penalties
        if length_ratio < 0.2:  # Very short
            length_score = length_ratio / 0.2
        elif length_ratio < 0.5:  # Short but acceptable
            length_score = 0.7 + (length_ratio - 0.2) * 0.3 / 0.3
        elif length_ratio > 2.5:  # Very long
            length_score = 2.5 / length_ratio
        else:  # Good length
            length_score = 1.0
    else:
        length_score = 0.5
    
    # ============================================
    # 6. Ensemble Score (Adjusted Weights)
    # ============================================
    ensemble_similarity = (
        sbert_similarity * 0.5 +      # Increased from 0.4
        keyword_match * 0.2 +          # Decreased from 0.3
        structure_similarity * 0.2 +   # Same
        length_score * 0.1             # Same
    )
    
    # ============================================
    # 7. Confidence Score
    # ============================================
    metric_variance = np.std([sbert_similarity, keyword_match, structure_similarity, length_score])
    confidence = 1.0 - min(metric_variance, 0.5) * 2
    
    # Boost confidence if answer length is reasonable
    if 0.5 <= length_ratio <= 1.5:
        confidence = min(confidence * 1.1, 1.0)
    
    # ============================================
    # 8. Evaluation Tag
    # ============================================
    if ensemble_similarity >= 0.85:
        eval_tag = "✅ Excellent"
    elif ensemble_similarity >= 0.7:
        eval_tag = "🟡 Good"
    elif ensemble_similarity >= 0.55:
        eval_tag = "⚠ Partial"
    else:
        eval_tag = "❌ Incorrect"
    
    return {
        "original_answer": original_answer,
        "corrected_answer": norm_student,
        "model_answer": model_answer,
        "similarity": round(float(ensemble_similarity), 2),
        "evaluation": eval_tag,
        "confidence": round(float(confidence), 2),
        "metrics": {
            "sbert": round(float(sbert_similarity), 2),
            "keywords": round(float(keyword_match), 2),
            "structure": round(float(structure_similarity), 2),
            "length": round(float(length_score), 2)
        }
    }

# ============================================================
# 4. EXCEL MODEL ANSWER HANDLER
# ============================================================

class ExcelModelAnswerHandler:
    """Handles reading and processing Excel files with model answers."""
    
    def __init__(self):
        self.model_answers = {}
        self.questions_info = {}
        self.keywords_by_question = {}
        self.model_answer_embeddings = {}
    
    def load_excel(self, excel_path):
        """
        Load model answers from Excel file.
        Expected Excel format (UPDATED):
        - Columns: Question No., Question, Model Answer, Marks
        """
        try:
            logger.info(f"Loading model answers from: {excel_path}")
            
            # Read Excel file
            df = pd.read_excel(excel_path)
            
            # Clean column names: strip whitespace and normalize
            df.columns = [str(col).strip() for col in df.columns]
            
            # Map the new column names to expected internal names
            column_mapping = {}
            for col in df.columns:
                col_lower = str(col).lower().strip()
                if 'question no' in col_lower:
                    column_mapping['question_id'] = col
                elif 'question' in col_lower and 'no' not in col_lower:
                    column_mapping['question_text'] = col
                elif 'model' in col_lower and 'answer' in col_lower:
                    column_mapping['model_answer'] = col
                elif 'marks' in col_lower:
                    column_mapping['max_score'] = col
            
            logger.debug(f"Detected column mapping: {column_mapping}")
            
            # Check required columns
            required_mappings = ['question_id', 'model_answer']
            missing_columns = [req for req in required_mappings if req not in column_mapping]
            
            if missing_columns:
                logger.error(f"Could not find required columns: {missing_columns}")
                logger.debug(f"Available columns: {list(df.columns)}")
                return False
            
            # Reset the dictionaries
            self.model_answers = {}
            self.questions_info = {}
            self.keywords_by_question = {}
            
            # Process each row
            valid_rows = 0
            for idx, row in df.iterrows():
                # Skip rows where question_id is NaN or empty
                question_id = str(row[column_mapping['question_id']]).strip()
                
                # Skip rows that don't look like valid questions
                if (pd.isna(row[column_mapping['question_id']]) or 
                    not question_id or 
                    question_id.lower() in ['total', 'total marks', 'sum'] or
                    not isinstance(question_id, str) or
                    question_id.replace('-', '').replace(' ', '').isdigit() is False and 
                    not any(c.isalpha() or c.isdigit() for c in question_id)):
                    continue
                
                # Get model answer
                model_answer = ""
                if pd.notna(row.get(column_mapping['model_answer'], None)):
                    model_answer = str(row[column_mapping['model_answer']]).strip()
                
                # Skip if no model answer
                if not model_answer:
                    continue
                
                # Store model answer
                self.model_answers[question_id] = model_answer
                
                # Get question text
                question_text = ""
                if 'question_text' in column_mapping and pd.notna(row.get(column_mapping['question_text'], None)):
                    question_text = str(row[column_mapping['question_text']]).strip()
                
                # Get max score
                max_score = 10.0  # default
                if 'max_score' in column_mapping and pd.notna(row.get(column_mapping['max_score'], None)):
                    try:
                        max_score = float(row[column_mapping['max_score']])
                    except (ValueError, TypeError):
                        max_score = 10.0
                
                # Store additional information
                self.questions_info[question_id] = {
                    'question_text': question_text if question_text else f'Question {question_id}',
                    'language': 'en',  # Default language
                    'max_score': max_score,
                    'keywords': []
                }
                
                # Extract keywords from question text and model answer
                if question_text:
                    keywords = self._extract_keywords(question_text, model_answer)
                    self.questions_info[question_id]['keywords'] = keywords
                    self.keywords_by_question[question_id] = keywords
                
                valid_rows += 1
                logger.info(f"Loaded Question {question_id}")
            
            logger.info(f"Loaded {valid_rows} valid model answers from Excel")
            
            if valid_rows == 0:
                logger.error("No valid questions found in Excel file")
                return False
            
            # Print summary
            logger.info("Model Answers Summary:")
            logger.info("-" * 50)
            for qid, info in self.questions_info.items():
                question_text_preview = info['question_text']
                if len(question_text_preview) > 50:
                    question_text_preview = question_text_preview[:47] + "..."
                
                keywords_preview = info['keywords'][:3]
                keywords_str = ', '.join(keywords_preview)
                if len(info['keywords']) > 3:
                    keywords_str += '...'
                
                logger.info(f"Question {qid}:")
                logger.info(f"  Text: {question_text_preview}")
                logger.info(f"  Max Score: {info['max_score']}")
                if keywords_str:
                    logger.info(f"  Keywords: {keywords_str}")
                logger.info("")
            
            # Precompute SBERT embeddings for model answers to avoid repeated encoding
            try:
                qids = list(self.model_answers.keys())
                if qids:
                    answers_norm = [normalize_mixed_text(self.model_answers[qid]) for qid in qids]
                    try:
                        embs = sbert.encode(answers_norm, convert_to_tensor=True)
                        for i, qid in enumerate(qids):
                            # Store tensor embedding per question id
                            self.model_answer_embeddings[qid] = embs[i]
                        logger.info(f"Cached embeddings for {len(qids)} model answers")
                    except Exception as e:
                        logger.warning(f"Failed to compute model answer embeddings: {e}")
            except Exception:
                pass

            return True
            
        except Exception as e:
            logger.exception(f"Error loading Excel file: {e}")
            return False
    
    def _extract_keywords(self, question_text, model_answer):
        """Extract keywords from question text and model answer."""
        keywords = []
        
        # Clean and split text
        text = f"{question_text} {model_answer}"
        text = re.sub(r'[^\w\s]', ' ', text.lower())
        words = text.split()
        
        # Remove common stopwords
        stopwords = set(['the', 'a', 'an', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 
                        'to', 'of', 'and', 'in', 'that', 'have', 'has', 'had', 'do', 'does',
                        'did', 'will', 'would', 'should', 'could', 'can', 'may', 'might',
                        'for', 'on', 'with', 'as', 'by', 'at', 'from', 'up', 'about', 'into',
                        'over', 'after', 'what', 'which', 'who', 'whom', 'this', 'that', 'these',
                        'those', 'am', 'is', 'are', 'was', 'were', 'been', 'being', 'have', 'has',
                        'had', 'do', 'does', 'did', 'shall', 'will', 'should', 'would', 'may',
                        'might', 'must', 'can', 'could'])
        
        # Add meaningful words as keywords
        for word in words:
            if (word not in stopwords and 
                len(word) > 2 and 
                not word.isdigit() and
                word not in keywords):
                keywords.append(word)
        
        return keywords[:10]  # Limit to 10 keywords
    
    def get_question_ids(self):
        """Return list of all question IDs."""
        return list(self.model_answers.keys())
    
    def get_model_answer(self, question_id):
        """Get model answer for a specific question."""
        return self.model_answers.get(question_id, "")
    
    def get_question_info(self, question_id):
        """Get all information for a specific question."""
        return self.questions_info.get(question_id, {})
    
    def get_keywords(self, question_id):
        """Get keywords for a specific question."""
        return self.keywords_by_question.get(question_id, [])
    
    def match_student_answers(self, ocr_results):
        """
        Match student OCR results with model questions.
        Returns structured data for evaluation.
        """
        matched_results = []
        
        for student in ocr_results:
            student_id = student['student_id']
            student_answers = student['answers']
            
            # Create evaluation structure
            evaluated_answers = {}
            total_score = 0
            max_total_score = 0
            
            # Debug: Print OCR keys for this student
            logger.debug(f"Student {student_id} OCR keys: {list(student_answers.keys())}")
            
            # Get list of question IDs from Excel
            question_ids = self.get_question_ids()
            logger.debug(f"Excel Question IDs: {question_ids}")
            
            # Strategy 1: Try to match by page number (page_1, page_2, etc.)
            # Create mapping between page numbers and question IDs
            page_to_question = {}
            
            # Simple mapping: page_1 -> first question, page_2 -> second question, etc.
            for i, qid in enumerate(question_ids, start=1):
                page_key = f"page_{i}"
                page_to_question[page_key] = qid
            
            logger.debug(f"Page to Question Mapping: {page_to_question}")
            
            # Process each question from Excel
            for qid in question_ids:
                student_answer = ""
                
                # Try multiple matching strategies
                
                # Strategy 1: Direct page mapping
                for page_key, mapped_qid in page_to_question.items():
                    if mapped_qid == qid and page_key in student_answers:
                        student_answer = student_answers[page_key].get("extracted_text", "")
                        if student_answer:
                            logger.debug(f"Matched {qid} to {page_key}")
                            break
                
                # Strategy 2: Search in all pages for question keywords
                if not student_answer:
                    question_info = self.get_question_info(qid)
                    question_text = question_info.get('question_text', '').lower()
                    keywords = self.get_keywords(qid)
                    
                    # Search through all pages for relevant content
                    best_match = ""
                    best_score = 0
                    
                    for page_key, page_data in student_answers.items():
                        page_text = page_data.get("extracted_text", "").lower()
                        
                        # Calculate keyword match score
                        match_score = 0
                        for keyword in keywords[:5]:  # Use top 5 keywords
                            if keyword.lower() in page_text:
                                match_score += 1
                        
                        # Also check if question words appear
                        if any(word in page_text for word in question_text.split()[:3]):
                            match_score += 2
                        
                        if match_score > best_score:
                            best_score = match_score
                            best_match = page_data.get("extracted_text", "")
                    
                    if best_score >= 2:  # At least 2 keyword matches
                        student_answer = best_match
                        logger.debug(f"Keyword-matched {qid} with score {best_score}")
                
                # Strategy 3: Try to extract from full processed image (page_4)
                if not student_answer and "page_4" in student_answers:
                    full_text = student_answers["page_4"].get("extracted_text", "")
                    # Try to extract answer based on question pattern
                    question_info = self.get_question_info(qid)
                    question_text = question_info.get('question_text', '')
                    
                    # Simple extraction: text after the question
                    if question_text and question_text in full_text:
                        start_idx = full_text.find(question_text) + len(question_text)
                        # Extract next few lines
                        lines = full_text[start_idx:].split('\n')
                        answer_lines = []
                        for line in lines[:5]:  # Take up to 5 lines after question
                            if line.strip() and not line.strip().startswith('Question'):
                                answer_lines.append(line.strip())
                        if answer_lines:
                            student_answer = ' '.join(answer_lines)
                            logger.info(f"Extracted {qid} from full text")
                
                # Get model answer and info
                model_answer = self.get_model_answer(qid)
                question_info = self.get_question_info(qid)
                keywords = self.get_keywords(qid)
                
                # Debug: Show what we found
                logger.debug(f"Question {qid}:")
                logger.debug(f"   Student answer length: {len(student_answer)} chars")
                logger.debug(f"   Student answer preview: {student_answer[:100]}{'...' if len(student_answer) > 100 else ''}")
                
                # Evaluate this answer (use cached model embedding if available)
                model_emb = self.model_answer_embeddings.get(qid)
                nlp_result = evaluate_pair(student_answer, model_answer, model_emb=model_emb)
                
                # Calculate score (using NLP similarity)
                similarity_score = nlp_result['similarity']
                max_score = question_info.get('max_score', 2.0)  # Default to 2.0 if not found
                score = similarity_score * max_score
                
                # Store evaluated answer
                evaluated_answers[qid] = {
                    "student_answer": student_answer,
                    "model_answer": model_answer,
                    "question_text": question_info.get('question_text', ''),
                    "language": question_info.get('language', 'en'),
                    "keywords": keywords,
                    "similarity_score": similarity_score,
                    "score": round(score, 2),
                    "max_score": max_score,
                    "evaluation": nlp_result['evaluation'],
                    "corrected_answer": nlp_result['corrected_answer']
                }
                
                total_score += score
                max_total_score += max_score
            
            # Calculate overall percentage
            overall_percentage = (total_score / max_total_score * 100) if max_total_score > 0 else 0
            
            # Determine overall grade
            overall_grade = self._calculate_grade(overall_percentage)
            
            matched_results.append({
                "student_id": student_id,
                "answers": evaluated_answers,
                "total_score": round(total_score, 2),
                "max_total_score": max_total_score,
                "percentage": round(overall_percentage, 2),
                "overall_grade": overall_grade,
                "total_questions": len(question_ids)
            })
        
        return matched_results
    
    def _calculate_grade(self, percentage):
        """Calculate letter grade based on percentage."""
        if percentage >= 90:
            return "A+"
        elif percentage >= 85:
            return "A"
        elif percentage >= 80:
            return "A-"
        elif percentage >= 75:
            return "B+"
        elif percentage >= 70:
            return "B"
        elif percentage >= 65:
            return "C+"
        elif percentage >= 60:
            return "C"
        elif percentage >= 55:
            return "D+"
        elif percentage >= 50:
            return "D"
        else:
            return "F"

# ============================================================
# 5. EVALUATION SYSTEM
# ============================================================

class ExamEvaluationSystem:
    def __init__(self, sbert_model_name=None):
        # Use cached sentence transformer; allow overriding via sbert_model_name
        model_name = sbert_model_name or 'paraphrase-multilingual-MiniLM-L12-v2'
        _entry = get_cached_model(model_name, None)
        self.model = _entry['model']
        
        # Initialize simple classifier
        X_train = np.array([[2], [4], [6], [8], [9], [1], [7], [5]])
        y_train = np.array([0, 0, 1, 2, 2, 0, 2, 1])
        self.clf = LogisticRegression()
        self.clf.fit(X_train, y_train)
        
        # Initialize Excel handler
        self.excel_handler = ExcelModelAnswerHandler()

    def clean_text(self, text):
        text = text.lower()
        text = re.sub(r'[^0-9a-z\u0600-\u06FF\s]', ' ', text)
        text = re.sub(r'\s+', ' ', text).strip()
        return text

    def keyword_match(self, student_answer, keywords):
        """Efficient keyword matching with lightweight short-circuit checks

        Strategy:
        - Normalize student text once
        - If keyword is a direct substring (or word-boundary match), accept immediately
        - For very short keywords (<=3 chars) avoid expensive fuzzy checks
        - Use fuzzy matching only as a fallback with a slightly higher threshold
        """
        if not student_answer or not keywords:
            return []

        s = str(student_answer).lower()
        # basic cleaning but keep Arabic and alphanumerics
        s_clean = re.sub(r"[^0-9a-z\u0600-\u06FFA-Za-z]", " ", s)
        found = []

        # Limit number of fuzzy calls per student to avoid worst-case O(N*M) behaviour
        fuzzy_calls = 0
        fuzzy_limit = max(50, len(keywords) * 2)

        for word in keywords:
            w = str(word).lower().strip()
            if not w:
                continue

            # Fast direct substring check
            if w in s_clean:
                found.append(word)
                continue

            # Short words: check word boundary only, avoid fuzzy
            if len(w) <= 3:
                if re.search(r"\b" + re.escape(w) + r"\b", s_clean):
                    found.append(word)
                continue

            # Avoid too many fuzzy calls
            if fuzzy_calls >= fuzzy_limit:
                continue

            # Fuzzy fallback (higher threshold for robustness)
            try:
                score = fuzz.partial_ratio(w, s_clean)
            except Exception:
                score = 0

            fuzzy_calls += 1
            if score >= 85:
                found.append(word)

        return found

    def semantic_similarity(self, answer1, answer2):
        emb = self.model.encode([answer1, answer2])
        sim = cosine_similarity([emb[0]], [emb[1]])[0][0]
        return sim

    def evaluate_answer(self, model_answer, student_answer, keywords, max_score=10, w_k=0.5, w_s=0.5):
        student_clean = self.clean_text(student_answer)
        model_clean = self.clean_text(model_answer)
        
        found_keywords = self.keyword_match(student_clean, keywords)
        keyword_score = len(found_keywords) / len(keywords) if keywords else 0
        
        sem_score = self.semantic_similarity(model_clean, student_clean)
        
        total_score = (keyword_score * w_k + sem_score * w_s) * max_score
        
        return {
            "Total Score": round(total_score, 2),
            "Semantic Similarity": round(sem_score, 3),
            "Keyword Score": round(keyword_score, 3),
            "Found Keywords": found_keywords,
            "Max Score": max_score
        }

    def classify_score(self, total_score):
        pred = self.clf.predict(np.array([[total_score]]))
        if pred[0] == 0:
            return "ضعيف"
        elif pred[0] == 1:
            return "متوسط"
        else:
            return "ممتاز"
    
    def evaluate_with_excel(self, ocr_results, excel_path, output_csv_path):
        """
        Main evaluation function using Excel model answers.
        """
        # Load Excel model answers
        if not self.excel_handler.load_excel(excel_path):
            logger.error("Failed to load Excel model answers")
            return False
        
        # Match and evaluate student answers
        logger.info("Evaluating student answers against model answers...")
        evaluation_results = self.excel_handler.match_student_answers(ocr_results)
        
        # Save detailed JSON results
        detailed_json_path = output_csv_path.replace('.csv', '_detailed.json')
        with open(detailed_json_path, 'w', encoding='utf-8') as f:
            json.dump(evaluation_results, f, ensure_ascii=False, indent=2)
        
        logger.info(f"Detailed evaluation saved to: {detailed_json_path}")

        # Also write a compact per-student JSON summary with per-answer scores
        try:
            per_student = []
            for res in evaluation_results:
                student_entry = {
                    'student_id': res.get('student_id'),
                    'answers': [],
                    'total_score': res.get('total_score', 0),
                    'max_total_score': res.get('max_total_score', 0),
                    'percentage': res.get('percentage', 0),
                    # Provide both keys for compatibility: 'grade' and explicit 'total_grade'
                    
                    'total_grade': res.get('overall_grade', None)
                }
                for qid, ans in res.get('answers', {}).items():
                    student_entry['answers'].append({
                        'question_id': qid,
                        'student_answer': ans.get('student_answer', ''),
                        'score': ans.get('score', 0),
                        'max_score': ans.get('max_score', 10)  # Include max_score for each question
                    })
                per_student.append(student_entry)

            per_student_path = os.path.join(os.path.dirname(output_csv_path), 'evaluation_results_per_student.json')
            with open(per_student_path, 'w', encoding='utf-8') as f:
                json.dump(per_student, f, ensure_ascii=False, indent=2)

            logger.info(f"Per-student summary saved to: {per_student_path}")
        except Exception as e:
            logger.exception(f"Failed to write per-student summary JSON: {e}")
        
        # Save summary CSV
        self._save_summary_csv(evaluation_results, output_csv_path)
        
        # Generate individual student reports
        self._generate_student_reports(evaluation_results, os.path.dirname(output_csv_path))
        
        return True
    
    def _save_summary_csv(self, evaluation_results, output_csv_path):
        """Save summary results to CSV file."""
        with open(output_csv_path, 'w', newline='', encoding='utf-8') as csvfile:
            fieldnames = [
                'Student_ID',
                'Total_Score',
                'Max_Score',
                'Percentage',
                'Grade',
                'Questions_Attempted',
                'Total_Questions'
            ]
            
            writer = csv.DictWriter(csvfile, fieldnames=fieldnames)
            writer.writeheader()
            
            for result in evaluation_results:
                # Count attempted questions (non-empty answers)
                attempted = sum(1 for qid, ans in result['answers'].items() 
                              if ans['student_answer'].strip())
                
                writer.writerow({
                    'Student_ID': result['student_id'],
                    'Total_Score': result['total_score'],
                    'Max_Score': result['max_total_score'],
                    'Percentage': result['percentage'],
                    'Grade': result['overall_grade'],
                    'Questions_Attempted': attempted,
                    'Total_Questions': result['total_questions']
                })
        
        logger.info(f"Summary CSV saved to: {output_csv_path}")
        
        # Also create detailed per-question CSV
        detailed_csv_path = output_csv_path.replace('.csv', '_per_question.csv')
        self._save_detailed_csv(evaluation_results, detailed_csv_path)
    
    def _save_detailed_csv(self, evaluation_results, output_path):
        """Save detailed per-question results to CSV."""
        with open(output_path, 'w', newline='', encoding='utf-8') as csvfile:
            fieldnames = [
                'Student_ID',
                'Question_ID',
                'Question_Text',
                'Student_Answer',
                'Model_Answer',
                'Similarity_Score',
                'Score',
                'Max_Score',
                'Evaluation',
                'Keywords_Found'
            ]
            
            writer = csv.DictWriter(csvfile, fieldnames=fieldnames)
            writer.writeheader()
            
            for result in evaluation_results:
                student_id = result['student_id']
                
                for qid, answer_data in result['answers'].items():
                    # Find which keywords were matched
                    student_clean = self.clean_text(answer_data['student_answer'])
                    keywords_found = self.keyword_match(student_clean, answer_data['keywords'])
                    
                    writer.writerow({
                        'Student_ID': student_id,
                        'Question_ID': qid,
                        'Question_Text': answer_data['question_text'][:100],  # Truncate if too long
                        'Student_Answer': answer_data['student_answer'][:200],  # Truncate
                        'Model_Answer': answer_data['model_answer'][:200],  # Truncate
                        'Similarity_Score': answer_data['similarity_score'],
                        'Score': answer_data['score'],
                        'Max_Score': answer_data['max_score'],
                        'Evaluation': answer_data['evaluation'],
                        'Keywords_Found': ', '.join(keywords_found) if keywords_found else 'None'
                    })
        
        logger.info(f"Detailed per-question CSV saved to: {output_path}")
    
    def _generate_student_reports(self, evaluation_results, output_dir):
        """Generate individual student report files."""
        reports_dir = os.path.join(output_dir, "student_reports")
        os.makedirs(reports_dir, exist_ok=True)
        
        for result in evaluation_results:
            student_id = result['student_id']
            report_path = os.path.join(reports_dir, f"{student_id}_report.txt")
            
            with open(report_path, 'w', encoding='utf-8') as f:
                f.write("=" * 60 + "\n")
                f.write(f"EXAM EVALUATION REPORT - Student ID: {student_id}\n")
                f.write("=" * 60 + "\n\n")
                
                f.write("📊 OVERALL RESULTS\n")
                f.write("-" * 40 + "\n")
                f.write(f"Total Score: {result['total_score']}/{result['max_total_score']}\n")
                f.write(f"Percentage: {result['percentage']}%\n")
                f.write(f"Grade: {result['overall_grade']}\n")
                f.write(f"Questions Attempted: {sum(1 for qid, ans in result['answers'].items() if ans['student_answer'].strip())}/{result['total_questions']}\n\n")
                
                f.write("📝 QUESTION-WISE EVALUATION\n")
                f.write("-" * 40 + "\n")
                
                for qid, answer_data in result['answers'].items():
                    f.write(f"\nQuestion {qid}:\n")
                    f.write(f"  Question: {answer_data['question_text'][:100]}{'...' if len(answer_data['question_text']) > 100 else ''}\n")
                    f.write(f"  Your Answer: {answer_data['student_answer'][:150]}{'...' if len(answer_data['student_answer']) > 150 else ''}\n")
                    f.write(f"  Model Answer: {answer_data['model_answer'][:150]}{'...' if len(answer_data['model_answer']) > 150 else ''}\n")
                    f.write(f"  Score: {answer_data['score']}/{answer_data['max_score']}\n")
                    f.write(f"  Similarity: {answer_data['similarity_score']:.2f}\n")
                    f.write(f"  Evaluation: {answer_data['evaluation']}\n")
                
                f.write("\n" + "=" * 60 + "\n")
                f.write("📈 PERFORMANCE ANALYSIS\n")
                f.write("-" * 40 + "\n")
                
                # Calculate strengths and weaknesses
                strong_questions = []
                weak_questions = []
                
                for qid, answer_data in result['answers'].items():
                    if answer_data['similarity_score'] >= 0.7:
                        strong_questions.append(qid)
                    elif answer_data['similarity_score'] <= 0.3:
                        weak_questions.append(qid)
                
                if strong_questions:
                    f.write(f"\n✅ Strong Areas (Questions: {', '.join(strong_questions)})\n")
                
                if weak_questions:
                    f.write(f"\n⚠️  Areas Needing Improvement (Questions: {', '.join(weak_questions)})\n")
                    f.write("   Consider reviewing these topics:\n")
                    for qid in weak_questions:
                        question_text = result['answers'][qid]['question_text']
                        f.write(f"   - Question {qid}: {question_text[:50]}...\n")
        
        logger.info(f"Individual student reports saved to: {reports_dir}")

# ============================================================
# MAIN INTEGRATED SYSTEM
# ============================================================

class HandwrittenExamEvaluator:
    """
    Fully integrated system for handwritten exam answer evaluation.
    Combines: preprocessing, OCR, NLP processing, and evaluation with Excel model answers.
    """
    def __init__(self, debug=False, sbert_model=None, qwen_model=None, ocr_mode='balanced'):
        self.debug = debug
        self.sbert_model = sbert_model
        self.qwen_model = qwen_model
        self.ocr_mode = ocr_mode
        
        # Initialize all subsystems
        logger.info("Initializing Handwritten Exam Evaluation System...")
        logger.info("=" * 60)
        
        self.preprocessor = ExamAnswerPreprocessor(debug_visuals=debug)
        ocr_model_name = qwen_model or "Qwen/Qwen2-VL-2B-Instruct"
        self.ocr_system = ExamOCREvaluator(model_name=ocr_model_name, mode=self.ocr_mode)
        self.evaluator = ExamEvaluationSystem(sbert_model_name=sbert_model)
        
        logger.info("All subsystems initialized successfully!")
        logger.info("=" * 60)
    
    def extract_zip(self, zip_path, extract_dir):
        """Extract zip and return the actual content directory."""
        with zipfile.ZipFile(zip_path, 'r') as z:
            z.extractall(extract_dir)
        
        # Check if there's only one folder in the extract_dir
        items = os.listdir(extract_dir)
        if len(items) == 1:
            single_item = os.path.join(extract_dir, items[0])
            if os.path.isdir(single_item):
                logger.info(f"Found single directory: {items[0]}")
                return single_item
        
        return extract_dir
    
    def find_student_folders(self, base_dir):
        """Recursively find all student folders containing images."""
        student_folders = []
        
        for root, dirs, files in os.walk(base_dir):
            # Check if this directory contains image files
            image_files = [f for f in files if f.lower().endswith(('.png', '.jpg', '.jpeg', '.tiff', '.bmp'))]
            
            if image_files:
                # This directory contains images, consider it a student folder
                student_folders.append(root)
                logger.info(f"Found student folder: {root} with {len(image_files)} images")
            elif dirs:
                # This directory has subdirectories but no images, continue searching
                continue
        
        return student_folders
    
    def create_output_zip(self, input_dir, output_zip_path):
        with zipfile.ZipFile(output_zip_path, 'w', zipfile.ZIP_DEFLATED) as z:
            for root, _, files in os.walk(input_dir):
                for f in files:
                    full = os.path.join(root, f)
                    arc = os.path.relpath(full, input_dir)
                    z.write(full, arc)
    
    def process_pipeline(self, input_zip_path, excel_model_path, output_dir, workers=1):
        """
        Complete pipeline from raw images to evaluated results with Excel model answers.
        
        Args:
            input_zip_path: Path to zip file containing student answer images
            excel_model_path: Path to Excel file with model answers
            output_dir: Directory to save all outputs
        """
        start_time = time.time()
        
        # Create output directory structure
        os.makedirs(output_dir, exist_ok=True)
        preprocessed_dir = os.path.join(output_dir, "preprocessed")
        ocr_results_path = os.path.join(output_dir, "ocr_results.json")
        evaluation_csv_path = os.path.join(output_dir, "evaluation_results.csv")
        
        logger.info("=" * 60)
        logger.info("STARTING COMPLETE EVALUATION PIPELINE")
        logger.info("=" * 60)
        
        # Check if Excel file exists
        if not os.path.exists(excel_model_path):
            logger.error(f"Excel model file not found: {excel_model_path}")
            return False
        
        # By default run all stages: preprocess -> ocr -> evaluate
        stages_to_run = ["preprocess", "ocr", "evaluate"]

        # Run preprocessing stage
        logger.info("STEP 1: IMAGE PREPROCESSING")
        logger.info("-" * 40)
        try:
            preprocessed_dir_actual, total_boxes = self._run_preprocessing_stage(input_zip_path, preprocessed_dir, workers=workers)
        except Exception as e:
            logger.exception(f"Preprocessing failed: {e}")
            return False

        logger.info(f"Preprocessing complete. Total cropped answer boxes: {total_boxes}")
        logger.info(f"Preprocessed images saved to: {preprocessed_dir_actual}")

        # Run OCR stage
        logger.info("STEP 2: TEXT EXTRACTION (OCR)")
        logger.info("-" * 40)
        try:
            ocr_results = self._run_ocr_stage(preprocessed_dir_actual)
        except Exception as e:
            logger.exception(f"OCR failed: {e}")
            return False

        ocr_data = {
            "exam_evaluation_results": ocr_results,
            "total_students": len(ocr_results),
            "model_used": self.ocr_system.model_name
        }

        with open(ocr_results_path, "w", encoding="utf-8") as f:
            json.dump(ocr_data, f, ensure_ascii=False, indent=2)

        logger.info(f"OCR complete. Results saved to: {ocr_results_path}")

        # Run evaluation stage
        logger.info("STEP 3: EVALUATION WITH EXCEL MODEL ANSWERS")
        logger.info("-" * 40)
        success = self._run_evaluation_stage(ocr_results, excel_model_path, evaluation_csv_path)
        if not success:
            logger.error("Evaluation failed")
            return False
        
        # Generate summary report
        logger.info("STEP 4: GENERATING SUMMARY REPORT")
        logger.info("-" * 40)
        
        summary_path = os.path.join(output_dir, "summary_report.txt")
        self._generate_summary_report(
            summary_path,
            input_zip_path,
            excel_model_path,
            output_dir,
            len(ocr_results),
            total_boxes,
            start_time
        )
        
        # Create final results ZIP
        logger.info("STEP 5: CREATING FINAL RESULTS PACKAGE")
        logger.info("-" * 40)
        
        results_zip_path = os.path.join(output_dir, "exam_results_package.zip")
        self._create_results_package(output_dir, results_zip_path)
        
        total_time = time.time() - start_time
        minutes, seconds = divmod(int(total_time), 60)
        
        logger.info("\n" + "=" * 60)
        logger.info(f"PIPELINE COMPLETE! Total time: {minutes} min {seconds} sec")
        logger.info("=" * 60)
        logger.info(f"All outputs saved in: {output_dir}")
        logger.info(f"Results package: {results_zip_path}")
        
        return True
    
    def _generate_summary_report(self, summary_path, input_zip, excel_path, 
                                output_dir, num_students, total_boxes, start_time):
        """Generate comprehensive summary report."""
        with open(summary_path, "w", encoding="utf-8") as f:
            f.write("=" * 70 + "\n")
            f.write("HANDWRITTEN EXAM EVALUATION SYSTEM - COMPREHENSIVE REPORT\n")
            f.write("=" * 70 + "\n\n")
            
            f.write("📋 SYSTEM INFORMATION\n")
            f.write("-" * 40 + "\n")
            f.write(f"Processing Date: {time.strftime('%Y-%m-%d %H:%M:%S')}\n")
            f.write(f"Input ZIP File: {input_zip}\n")
            f.write(f"Excel Model File: {excel_path}\n")
            f.write(f"Output Directory: {output_dir}\n\n")
            
            f.write("📊 PROCESSING STATISTICS\n")
            f.write("-" * 40 + "\n")
            f.write(f"Total Students Processed: {num_students}\n")
            f.write(f"Total Answer Boxes Extracted: {total_boxes}\n")
            f.write(f"Average Boxes per Student: {total_boxes/num_students if num_students > 0 else 0:.1f}\n\n")
            
            f.write("📁 GENERATED FILES\n")
            f.write("-" * 40 + "\n")
            f.write("1. Preprocessed Images Folder:\n")
            f.write("   - Contains cropped answer boxes for each student\n")
            f.write("   - Includes debug visualizations (if enabled)\n\n")
            
            f.write("2. OCR Results (ocr_results.json):\n")
            f.write("   - Raw text extracted from all answer boxes\n")
            f.write("   - Structured by student and page\n\n")
            
            f.write("3. Evaluation Files:\n")
            f.write("   - evaluation_results.csv: Summary scores for all students\n")
            f.write("   - evaluation_results_per_question.csv: Detailed per-question scores\n")
            f.write("   - evaluation_results_detailed.json: Complete evaluation data\n\n")
            
            f.write("4. Student Reports Folder:\n")
            f.write("   - Individual PDF/text reports for each student\n")
            f.write("   - Includes question-wise feedback and suggestions\n\n")
            
            f.write("5. Exam Results Package (exam_results_package.zip):\n")
            f.write("   - Complete archive of all results\n")
            f.write("   - Ready for distribution or archiving\n\n")
            
            total_time = time.time() - start_time
            minutes, seconds = divmod(int(total_time), 60)
            
            f.write("⏱️  PERFORMANCE METRICS\n")
            f.write("-" * 40 + "\n")
            f.write(f"Total Processing Time: {minutes} minutes {seconds} seconds\n")
            f.write(f"Time per Student: {total_time/num_students if num_students > 0 else 0:.2f} seconds\n")
            f.write(f"Time per Answer Box: {total_time/total_boxes if total_boxes > 0 else 0:.2f} seconds\n\n")
            
            f.write("🔧 TECHNICAL DETAILS\n")
            f.write("-" * 40 + "\n")
            f.write("OCR Model: Qwen2-VL-2B-Instruct\n")
            f.write("NLP Model: paraphrase-multilingual-MiniLM-L12-v2\n")
            f.write("Evaluation Method: Semantic Similarity + Keyword Matching\n")
            f.write("Spelling Correction: Enabled for English and Arabic\n\n")
            
            f.write("=" * 70 + "\n")
            f.write("END OF REPORT\n")
            f.write("=" * 70 + "\n")
        
        logger.info(f"Summary report saved to: {summary_path}")
    
    def _create_results_package(self, output_dir, zip_path):
        """Create a ZIP package of all results."""
        with zipfile.ZipFile(zip_path, 'w', zipfile.ZIP_DEFLATED) as z:
            for root, _, files in os.walk(output_dir):
                for file in files:
                    # Skip the package zip itself if it exists
                    if file == os.path.basename(zip_path):
                        continue
                    
                    file_path = os.path.join(root, file)
                    arcname = os.path.relpath(file_path, output_dir)
                    z.write(file_path, arcname)
        
        logger.info(f"Results package created: {zip_path}")

    # -----------------------
    # Pipeline stage helpers
    # -----------------------
    def _run_preprocessing_stage(self, input_zip_path, preprocessed_dir, workers=1):
        """Extract input zip and preprocess all student folders into `preprocessed_dir`.

        Returns: (preprocessed_dir, total_boxes)
        """
        # Ensure output directory is ready and avoid unnecessary temp copying by
        # writing preprocessed student outputs directly into `preprocessed_dir`.
        if os.path.exists(preprocessed_dir):
            shutil.rmtree(preprocessed_dir)
        os.makedirs(preprocessed_dir, exist_ok=True)

        with tempfile.TemporaryDirectory() as tmp:
            extract_dir = os.path.join(tmp, "input")

            logger.info("Extracting input zip...")
            actual_extract_dir = self.extract_zip(input_zip_path, extract_dir)

            logger.info(f"Searching for student folders in: {actual_extract_dir}")
            student_folders = self.find_student_folders(actual_extract_dir)

            if not student_folders:
                raise RuntimeError("No student folders found in extracted input.")

            # Parallelize preprocessing across students using threads. Each worker
            # creates its own ExamAnswerPreprocessor to avoid shared-state races.
            total_boxes = 0
            if workers is None or workers < 1:
                workers = 1

            def _worker(student_folder):
                # determine student_id and per-student output dir under preprocessed_dir
                student_id = os.path.basename(student_folder) or os.path.basename(os.path.dirname(student_folder))
                student_output_dir = os.path.join(preprocessed_dir, student_id)
                os.makedirs(student_output_dir, exist_ok=True)

                # instantiate a fresh preprocessor per thread
                p = ExamAnswerPreprocessor(debug_visuals=self.preprocessor.debug_visuals)
                try:
                    cnt = p.process_student_folder(student_folder, student_output_dir)
                except Exception as e:
                    logger.exception(f"Error in preprocessing {student_folder}: {e}")
                    cnt = 0
                return (student_folder, cnt)

            if len(student_folders) == 1 or workers == 1:
                for student_folder in student_folders:
                    student_id = os.path.basename(student_folder) or os.path.basename(os.path.dirname(student_folder))
                    student_output_dir = os.path.join(preprocessed_dir, student_id)
                    os.makedirs(student_output_dir, exist_ok=True)
                    print(f"Processing student folder: {student_folder} (ID: {student_id})")
                    cnt = self.preprocessor.process_student_folder(student_folder, student_output_dir)
                    total_boxes += cnt
                    print(f"  -> Processed {cnt} answer boxes")
            else:
                max_workers = min(workers, len(student_folders))
                print(f"Processing {len(student_folders)} student folders with {max_workers} workers...")
                with concurrent.futures.ThreadPoolExecutor(max_workers=max_workers) as ex:
                    futures = {ex.submit(_worker, sf): sf for sf in student_folders}
                    for fut in concurrent.futures.as_completed(futures):
                        sf = futures[fut]
                        try:
                            _, cnt = fut.result()
                        except Exception as e:
                            print(f"⚠️ Error processing {sf}: {e}")
                            cnt = 0
                        total_boxes += cnt
                        print(f"  -> Processed {sf}: {cnt} answer boxes")

        return preprocessed_dir, total_boxes

    def _run_ocr_stage(self, preprocessed_dir, batch_size=4):
        """Run OCR on preprocessed_dir using batched inference.

        Args:
            preprocessed_dir: directory with per-student preprocessed images
            batch_size: number of images to process per model batch (default=4)

        Returns: ocr_results (list)
        """
        ocr_results = []

        student_folders = self.find_student_folders(preprocessed_dir)
        if not student_folders:
            raise RuntimeError("No student folders found in preprocessed directory.")

        for student_dir in tqdm(student_folders, desc="OCR students", unit="student"):
            student_dir = Path(student_dir)
            student_id = student_dir.name
            image_files = sorted(
                [f for f in student_dir.glob("*.jpg")] +
                [f for f in student_dir.glob("*.jpeg")] +
                [f for f in student_dir.glob("*.png")],
                key=lambda x: x.name
            )

            answers = {}
            # process in batches
            for i in range(0, len(image_files), batch_size):
                batch = image_files[i:i+batch_size]
                images = []
                names = []
                for f in batch:
                    names.append(f.name)
                    try:
                        img = Image.open(f).convert("RGB")
                    except Exception as e:
                        print(f"⚠️ Skipping {f}: {e}")
                        img = None
                    images.append(img)

                # Filter valid images and keep mapping
                valid_imgs = [im for im in images if im is not None]
                texts = []
                if valid_imgs:
                    try:
                        with torch.no_grad():
                            texts = self.ocr_system.extract_texts_from_images_batch(valid_imgs)
                    except Exception as e:
                        print(f"⚠️ Batch OCR under no_grad failed: {e} — falling back to normal call")
                        texts = self.ocr_system.extract_texts_from_images_batch(valid_imgs)

                    # Clear GPU cache after each batch to free intermediate buffers
                    try:
                        if torch.cuda.is_available():
                            torch.cuda.empty_cache()
                    except Exception:
                        pass

                vi = 0
                for j, name in enumerate(names, start=1):
                    page_num = i + j
                    if images[j-1] is None:
                        text = ""
                    else:
                        text = texts[vi] if vi < len(texts) else ""
                        vi += 1

                    answers[f"page_{page_num}"] = {"image_file": name, "extracted_text": text}

                # close images to free memory
                for im in images:
                    try:
                        if im is not None:
                            im.close()
                    except:
                        pass

            ocr_results.append({"student_id": student_id, "answers": answers})

        return ocr_results

    def _run_evaluation_stage(self, ocr_results, excel_model_path, evaluation_csv_path):
        return self.evaluator.evaluate_with_excel(ocr_results, excel_model_path, evaluation_csv_path)
    
    def process_single_image(self, image_path, excel_model_path, output_dir, debug=False):
        """Process a single image through the pipeline with Excel model answers."""
        os.makedirs(output_dir, exist_ok=True)
        
        logger.info(f"Processing single image: {image_path}")
        
        # Check if Excel file exists
        if not os.path.exists(excel_model_path):
            logger.error(f"Excel model file not found: {excel_model_path}")
            return False
        
        # Load Excel model answers
        excel_handler = ExcelModelAnswerHandler()
        if not excel_handler.load_excel(excel_model_path):
            logger.error("Failed to load Excel model answers")
            return False
        
        # Preprocess
        cropped_boxes, full_processed = self.preprocessor.preprocess_image(image_path)
        
        # Save preprocessed results
        for i, (box_img, _) in enumerate(cropped_boxes):
            cv2.imwrite(os.path.join(output_dir, f"answer_box_{i+1}.png"), box_img)
        cv2.imwrite(os.path.join(output_dir, "full_processed.png"), full_processed)
        
        # OCR for each box
        ocr_results = []
        for i, (box_img, _) in enumerate(cropped_boxes):
            # Convert numpy array to PIL Image
            box_pil = Image.fromarray(box_img)
            text = self.ocr_system.extract_text_from_image(box_pil)
            ocr_results.append({
                "box_id": i+1,
                "extracted_text": text
            })
        
        # Match with Excel questions
        question_ids = excel_handler.get_question_ids()
        evaluation_results = []
        
        print(f"\n📊 Matching {len(ocr_results)} answers with {len(question_ids)} model questions...")
        
        for i, ocr_result in enumerate(ocr_results):
            if i < len(question_ids):
                qid = question_ids[i]
                model_answer = excel_handler.get_model_answer(qid)
                question_info = excel_handler.get_question_info(qid)
                
                # Evaluate (use cached model embedding if available)
                model_emb = excel_handler.model_answer_embeddings.get(qid) if hasattr(excel_handler, 'model_answer_embeddings') else None
                nlp_result = evaluate_pair(ocr_result['extracted_text'], model_answer, model_emb=model_emb)
                
                evaluation_results.append({
                    "question_id": qid,
                    "question_text": question_info.get('question_text', ''),
                    "student_answer": ocr_result['extracted_text'],
                    "model_answer": model_answer,
                    "similarity_score": nlp_result['similarity'],
                    "evaluation": nlp_result['evaluation'],
                    "max_score": question_info.get('max_score', 10.0),
                    "score": nlp_result['similarity'] * question_info.get('max_score', 10.0)
                })
        
        # Save results
        results_path = os.path.join(output_dir, "single_image_evaluation.json")
        with open(results_path, "w", encoding="utf-8") as f:
            json.dump({
                "image_file": os.path.basename(image_path),
                "total_boxes": len(cropped_boxes),
                "evaluations": evaluation_results
            }, f, ensure_ascii=False, indent=2)
        
        # Print summary
        print("\n📈 EVALUATION SUMMARY:")
        print("-" * 50)
        total_score = sum(r['score'] for r in evaluation_results)
        max_score = sum(r['max_score'] for r in evaluation_results)
        
        print(f"Total Score: {total_score:.2f}/{max_score:.2f}")
        print(f"Percentage: {(total_score/max_score*100):.1f}%")
        
        print(f"\n✅ Processed {len(cropped_boxes)} boxes")
        print(f"📝 Evaluation results saved to: {results_path}")
        
        return evaluation_results

# ============================================================
# COMMAND LINE INTERFACE
# ============================================================

def main():
    parser = argparse.ArgumentParser(
        description="Fully Integrated Handwritten Exam Answer Evaluation System with Excel Model Answers"
    )
    parser.add_argument("--input", type=str, required=True,
                       help="Input ZIP file containing student answer images")
    parser.add_argument("--excel", type=str, required=True,
                       help="Excel file with model answers (Question No., Question, Model Answer, Marks)")
    parser.add_argument("--output", type=str, required=True,
                       help="Output directory for all results")
    parser.add_argument("--single", type=str,
                       help="Path to single image for testing (instead of zip)")
    parser.add_argument("--debug", action="store_true",
                       help="Enable debug visualizations")
    parser.add_argument("--ocr-mode", type=str, choices=["fast", "balanced", "accurate"], default="balanced",
                       help="OCR quality/speed mode: fast, balanced, accurate")
    parser.add_argument("--sbert-path", type=str, default=None,
                       help="Local path or name for Sentence-BERT model (offline)")
    parser.add_argument("--qwen-path", type=str, default=None,
                       help="Local path or name for Qwen multimodal model (offline)")
    parser.add_argument("--workers", type=int, default=max(1, (os.cpu_count() or 2) - 1),
                       help="Number of parallel workers for preprocessing (default: CPU count - 1)")
    
    args = parser.parse_args()
    
    # Initialize the complete system
    evaluator = HandwrittenExamEvaluator(debug=args.debug, sbert_model=args.sbert_path, qwen_model=args.qwen_path, ocr_mode=args.ocr_mode)
    
    if args.single:
        # Process single image
        evaluator.process_single_image(args.single, args.excel, args.output, args.debug)
    else:
        # Run complete pipeline with Excel model answers
        success = evaluator.process_pipeline(args.input, args.excel, args.output, workers=args.workers)
        
        if not success:
            print("❌ Pipeline execution failed!")
            return 1
    
    return 0


def create_excel_template(template_path="model_answers_template.xlsx"):
    """Create a template Excel file for model answers."""
    data = {
        'Question No.': [1, 2, 3, 4, 5],
        'Question': [
            'What is the function of the heart?',
            'What is the boiling point of water?',
            'ما هي وظيفة القلب؟',
            'ما هي الجاذبية؟',
            'What is photosynthesis?'
        ],
        'Model Answer': [
            'The heart pumps blood throughout the body',
            'The boiling point of water is 100 degrees Celsius',
            'القلب يضخ الدم إلى جميع أجزاء الجسم',
            'الجاذبية هي القوة التي تجذب الأجسام نحو الأرض',
            'Photosynthesis is the process by which plants convert sunlight into energy'
        ],
        'Marks': [10, 10, 10, 10, 10]
    }
    
    df = pd.DataFrame(data)
    df.to_excel(template_path, index=False)
    print(f"✅ Excel template created: {template_path}")
    print("📝 Please fill in your model answers and update the file as needed.")


if __name__ == "__main__":
    # Create template if requested
    import sys
    if len(sys.argv) == 2 and sys.argv[1] == "--create-template":
        create_excel_template()
    else:
        main()