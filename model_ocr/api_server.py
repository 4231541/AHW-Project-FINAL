from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
import asyncio
import os
import traceback
import torch
from full import HandwrittenExamEvaluator

app = FastAPI(
    title="AI Exam Grading System - OCR API",
    description="FastAPI server for handwritten exam evaluation using OCR and AI",
    version="1.0.0"
)

# Add CORS middleware
app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],  # In production, specify exact origins
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

class RunRequest(BaseModel):
    input_zip: str
    excel: str
    output_dir: str
    workers: int = 1
    ocr_mode: str = 'balanced'
    sbert_model: str | None = None
    qwen_model: str | None = None


@app.get("/")
async def root():
    """Root endpoint with API information"""
    return {
        "name": "AI Exam Grading System - OCR API",
        "version": "1.0.0",
        "status": "running",
        "endpoints": {
            "health": "/health",
            "run": "/run (POST)",
            "docs": "/docs"
        }
    }


@app.get("/health")
async def health():
    """Health check endpoint with system information"""
    cuda_available = torch.cuda.is_available()
    
    gpu_info = {}
    if cuda_available:
        try:
            gpu_info = {
                "available": True,
                "count": torch.cuda.device_count(),
                "devices": []
            }
            for i in range(torch.cuda.device_count()):
                props = torch.cuda.get_device_properties(i)
                gpu_info["devices"].append({
                    "id": i,
                    "name": torch.cuda.get_device_name(i),
                    "total_memory_gb": round(props.total_memory / 1024**3, 2),
                    "compute_capability": f"{props.major}.{props.minor}"
                })
        except Exception as e:
            gpu_info = {"available": True, "error": str(e)}
    else:
        gpu_info = {"available": False, "message": "CUDA not available, using CPU"}
    
    return {
        "status": "ok",
        "gpu": gpu_info,
        "torch_version": torch.__version__,
        "cuda_version": torch.version.cuda if cuda_available else None
    }


@app.post("/run")
async def run_evaluation(req: RunRequest):
    """
    Run OCR and evaluation pipeline on exam papers
    
    Args:
        input_zip: Path to ZIP file containing student exam papers
        excel: Path to Excel file with model answers
        output_dir: Directory to save results
        workers: Number of parallel workers (default: 1)
        ocr_mode: OCR quality mode - 'fast', 'balanced', or 'accurate' (default: 'balanced')
        sbert_model: Optional custom SBERT model name
        qwen_model: Optional custom Qwen model name
    
    Returns:
        success: Boolean indicating if processing succeeded
        output_dir: Path to output directory with results
    """
    # Validate paths
    if not os.path.exists(req.input_zip):
        raise HTTPException(
            status_code=400,
            detail={
                "error": "Input ZIP file not found",
                "path": req.input_zip,
                "message": "Please provide a valid path to the exam papers ZIP file"
            }
        )
    
    if not os.path.exists(req.excel):
        raise HTTPException(
            status_code=400,
            detail={
                "error": "Excel model answers file not found",
                "path": req.excel,
                "message": "Please provide a valid path to the model answers Excel file"
            }
        )
    
    # Validate OCR mode
    valid_modes = ['fast', 'balanced', 'accurate']
    if req.ocr_mode not in valid_modes:
        raise HTTPException(
            status_code=400,
            detail={
                "error": "Invalid OCR mode",
                "provided": req.ocr_mode,
                "valid_modes": valid_modes
            }
        )
    
    # Create output directory if it doesn't exist
    try:
        os.makedirs(req.output_dir, exist_ok=True)
    except Exception as e:
        raise HTTPException(
            status_code=500,
            detail={
                "error": "Failed to create output directory",
                "path": req.output_dir,
                "message": str(e)
            }
        )
    
    # Initialize evaluator
    try:
        evaluator = HandwrittenExamEvaluator(
            debug=False,
            sbert_model=req.sbert_model,
            qwen_model=req.qwen_model,
            ocr_mode=req.ocr_mode
        )
    except Exception as e:
        raise HTTPException(
            status_code=500,
            detail={
                "error": "Failed to initialize evaluator",
                "message": str(e),
                "trace": traceback.format_exc()
            }
        )
    
    # Run the pipeline
    try:
        success = await asyncio.to_thread(
            evaluator.process_pipeline,
            req.input_zip,
            req.excel,
            req.output_dir,
            req.workers
        )
        
        return {
            "success": bool(success),
            "output_dir": req.output_dir,
            "message": "Processing completed successfully" if success else "Processing failed"
        }
        
    except Exception as e:
        error_msg = f"Error processing pipeline: {str(e)}"
        print(error_msg)
        traceback.print_exc()
        # Return a 500 response with the error details instead of crashing
        return JSONResponse(
            status_code=500,
            content={
                "success": False, 
                "error": error_msg,
                "traceback": traceback.format_exc()
            }
        )
